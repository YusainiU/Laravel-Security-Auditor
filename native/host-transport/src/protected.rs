use std::fs;
use std::io;
use std::os::unix::fs::{FileTypeExt, MetadataExt};
use std::path::Path;

#[derive(Clone, Copy)]
pub enum Kind { Socket, Executable }

fn denied() -> io::Error {
    io::Error::new(io::ErrorKind::PermissionDenied, "Untrusted infrastructure path")
}

fn valid_name(path: &str, kind: Kind) -> bool {
    let prefix = match kind { Kind::Socket => "/run/", Kind::Executable => "/usr/local/libexec/" };
    path.starts_with(prefix) && path.len() <= match kind { Kind::Socket => 107, Kind::Executable => 4096 }
        && path.split('/').skip(1).all(|part| !part.is_empty() && part != "." && part != ".."
            && part.bytes().all(|b| b.is_ascii_alphanumeric() || b"_.-".contains(&b)))
}

fn valid_metadata(uid: u32, mode: u32, kind: Option<Kind>, nlink: u64) -> bool {
    if uid != 0 { return false; }
    match kind {
        None => mode & 0o170000 == 0o040000 && mode & 0o022 == 0,
        Some(Kind::Socket) => mode & 0o170000 == 0o140000 && mode & 0o007 == 0 && nlink == 1,
        Some(Kind::Executable) => mode & 0o170000 == 0o100000 && mode & 0o6022 == 0
            && mode & 0o111 != 0 && nlink == 1,
    }
}

pub fn validate(path: &str, kind: Kind) -> io::Result<()> {
    if !valid_name(path, kind) { return Err(denied()); }
    let leaf = Path::new(path);
    for entry in leaf.ancestors() {
        let meta = fs::symlink_metadata(entry).map_err(|_| denied())?;
        let expected = if entry == leaf { Some(kind) } else { None };
        if meta.file_type().is_symlink()
            || !valid_metadata(meta.uid(), meta.mode(), expected, meta.nlink())
            || (matches!(expected, Some(Kind::Socket)) && !meta.file_type().is_socket()) {
            return Err(denied());
        }
    }
    Ok(())
}

#[cfg(test)]
mod tests {
    use super::*;
    #[test]
    fn rejects_noncanonical_names() {
        for path in ["/tmp/a.sock", "/run/../a.sock", "/run//a.sock", "/run/a.sock/", "/run/a b.sock", "run/a.sock"] {
            assert!(!valid_name(path, Kind::Socket));
        }
        assert!(valid_name("/run/a/controller.sock", Kind::Socket));
        assert!(valid_name("/usr/local/libexec/a/helper", Kind::Executable));
    }
    #[test]
    fn rejects_unsafe_metadata() {
        assert!(valid_metadata(0, 0o040755, None, 2));
        assert!(!valid_metadata(1000, 0o040755, None, 2));
        assert!(!valid_metadata(0, 0o040775, None, 2));
        assert!(!valid_metadata(0, 0o120777, None, 1));
        assert!(valid_metadata(0, 0o140660, Some(Kind::Socket), 1));
        assert!(!valid_metadata(0, 0o140666, Some(Kind::Socket), 1));
        assert!(valid_metadata(0, 0o100755, Some(Kind::Executable), 1));
        for mode in [0o104755, 0o102755, 0o100775, 0o100644] {
            assert!(!valid_metadata(0, mode, Some(Kind::Executable), 1));
        }
        assert!(!valid_metadata(0, 0o100755, Some(Kind::Executable), 2));
    }
    #[test]
    fn missing_path_fails_closed() {
        assert!(validate("/run/nonexistent-auditor-test/controller.sock", Kind::Socket).is_err());
    }
}

#![cfg(target_os = "linux")]

pub mod protected;
pub mod transport;

use std::io;
use std::os::fd::AsRawFd;
use std::os::unix::net::UnixStream;

#[derive(Debug, PartialEq, Eq)]
pub struct PeerIdentity {
    pub pid: libc::pid_t,
    pub uid: libc::uid_t,
    pub gid: libc::gid_t,
}

pub fn peer_identity(stream: &UnixStream) -> io::Result<PeerIdentity> {
    let mut credentials: libc::ucred = unsafe { std::mem::zeroed() };
    let mut length = std::mem::size_of::<libc::ucred>() as libc::socklen_t;
    // The kernel writes at most length bytes into the initialized ucred.
    let result = unsafe {
        libc::getsockopt(
            stream.as_raw_fd(),
            libc::SOL_SOCKET,
            libc::SO_PEERCRED,
            (&mut credentials as *mut libc::ucred).cast(),
            &mut length,
        )
    };
    if result != 0 {
        return Err(io::Error::last_os_error());
    }
    if length as usize != std::mem::size_of::<libc::ucred>() || credentials.pid <= 0 {
        return Err(io::Error::new(io::ErrorKind::InvalidData, "Invalid peer credentials"));
    }
    Ok(PeerIdentity { pid: credentials.pid, uid: credentials.uid, gid: credentials.gid })
}

pub fn require_root_peer(stream: &UnixStream) -> io::Result<()> {
    if peer_identity(stream)?.uid != 0 {
        return Err(io::Error::new(io::ErrorKind::PermissionDenied, "Untrusted controller identity"));
    }
    Ok(())
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn kernel_reports_current_process_credentials() {
        let (left, right) = UnixStream::pair().unwrap();
        for stream in [&left, &right] {
            let peer = peer_identity(stream).unwrap();
            assert_eq!(peer.pid, std::process::id() as libc::pid_t);
            assert_eq!(peer.uid, unsafe { libc::geteuid() });
            assert_eq!(peer.gid, unsafe { libc::getegid() });
        }
    }

    #[test]
    fn root_policy_matches_kernel_uid() {
        let (left, _right) = UnixStream::pair().unwrap();
        assert_eq!(require_root_peer(&left).is_ok(), unsafe { libc::geteuid() } == 0);
    }
}

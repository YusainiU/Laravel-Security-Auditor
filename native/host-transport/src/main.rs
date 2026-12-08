use security_auditor_host_transport::{protected::{self, Kind}, transport};
use std::io::{self, Read, Write};
use std::process::ExitCode;

const SOCKET: &str = "/run/security-auditor/controller.sock";
const EXECUTABLE: &str = "/usr/local/libexec/security-auditor/host-transport";

fn valid_request(input: &[u8]) -> bool {
    let Ok(s) = std::str::from_utf8(input) else { return false; };
    let Some(s) = s.strip_prefix("{\"version\":1,\"action\":\"") else { return false; };
    let Some((action, rest)) = s.split_once("\",\"operation_id\":") else { return false; };
    let Some((id, nonce)) = rest.split_once(",\"nonce\":\"") else { return false; };
    let Some(nonce) = nonce.strip_suffix("\"}\n") else { return false; };
    let hex = |b: u8| b.is_ascii_digit() || (b'a'..=b'f').contains(&b);
    if nonce.len()!=64 || !nonce.bytes().all(hex) { return false; }
    if action=="capability" { return id=="null"; }
    if !matches!(action,"acquire"|"inspect"|"release"|"verify_dependencies") { return false; }
    let Some(id) = id.strip_prefix('"').and_then(|v| v.strip_suffix('"')) else { return false; };
    id.len()==36 && id.bytes().enumerate().all(|(i,b)| if matches!(i,8|13|18|23) { b==b'-' } else { hex(b) })
}

fn run() -> io::Result<()> {
    let args: Vec<_> = std::env::args_os().skip(1).collect();
    if args.len()!=1 || args[0]!="exchange" || unsafe { libc::geteuid() }==0 {
        return Err(io::Error::other("Refused"));
    }
    protected::validate(EXECUTABLE, Kind::Executable)?;
    if std::env::current_exe()? != std::path::Path::new(EXECUTABLE) {
        return Err(io::Error::other("Refused"));
    }
    // Process-wide hard deadline includes stdin and stdout, not just socket IO.
    unsafe { libc::alarm(35); }
    let mut request=Vec::new();
    io::stdin().take(4097).read_to_end(&mut request)?;
    if request.len()>4096 || !valid_request(&request) { return Err(io::Error::other("Refused")); }
    let response=transport::exchange(SOCKET,&request,30)?;
    io::stdout().write_all(&response)?;
    io::stdout().flush()?;
    Ok(())
}

fn main() -> ExitCode {
    if run().is_ok() { ExitCode::SUCCESS } else { ExitCode::from(2) }
}

#[cfg(test)]
mod tests {
    use super::*;
    #[test]
    fn strict_request_schema() {
        let nonce="a".repeat(64);
        let good=format!("{{\"version\":1,\"action\":\"capability\",\"operation_id\":null,\"nonce\":\"{nonce}\"}}\n");
        assert!(valid_request(good.as_bytes()));
        for bad in [good.replace("capability","unknown"),good.replace("null","0"),good.replace(&nonce,"bad"),format!("{good}\n")] {
            assert!(!valid_request(bad.as_bytes()));
        }
        let acquire=good.replace("capability","acquire").replace("null","\"12345678-abcd-4321-9876-123456789abc\"");
        assert!(valid_request(acquire.as_bytes()));
        let verify = acquire.replace("acquire", "verify_dependencies");
        assert!(valid_request(verify.as_bytes()));
        assert!(!valid_request(good.replace("capability", "verify_dependencies").as_bytes()));
        assert!(!valid_request(acquire.replace("abcd","ABCD").as_bytes()));
    }
}

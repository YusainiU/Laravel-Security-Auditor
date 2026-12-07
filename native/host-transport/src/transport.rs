use crate::{protected::{self, Kind}, require_root_peer};
use std::io::{self, Read, Write};
use std::net::Shutdown;
use std::os::fd::{AsRawFd, FromRawFd, OwnedFd};
use std::os::unix::net::UnixStream;
use std::time::{Duration, Instant};

const MAX: usize = 4096;
fn invalid() -> io::Error { io::Error::new(io::ErrorKind::InvalidData, "Invalid transport message") }
fn timeout() -> io::Error { io::Error::new(io::ErrorKind::TimedOut, "Transport deadline exceeded") }

fn wait(fd: i32, events: i16, deadline: Instant) -> io::Result<()> {
    loop {
        let remaining = deadline.checked_duration_since(Instant::now()).ok_or_else(timeout)?;
        let millis = remaining.as_millis().max(1).min(i32::MAX as u128) as i32;
        let mut p = libc::pollfd { fd, events, revents: 0 };
        // One initialized poll descriptor, valid for the duration of this call.
        let result = unsafe { libc::poll(&mut p, 1, millis) };
        if Instant::now() >= deadline { return Err(timeout()); }
        if result > 0 {
            if p.revents & libc::POLLNVAL != 0 { return Err(invalid()); }
            return Ok(());
        }
        if result == 0 { continue; }
        let error = io::Error::last_os_error();
        if error.kind() != io::ErrorKind::Interrupted { return Err(error); }
    }
}

fn connect(path: &str, deadline: Instant) -> io::Result<UnixStream> {
    let mut address: libc::sockaddr_un = unsafe { std::mem::zeroed() };
    if path.len() >= address.sun_path.len() { return Err(invalid()); }
    address.sun_family = libc::AF_UNIX as libc::sa_family_t;
    for (dst, src) in address.sun_path.iter_mut().zip(path.bytes()) { *dst = src as libc::c_char; }
    // Own the descriptor immediately; all error paths close it.
    let raw = unsafe { libc::socket(libc::AF_UNIX, libc::SOCK_STREAM | libc::SOCK_NONBLOCK | libc::SOCK_CLOEXEC, 0) };
    if raw < 0 { return Err(io::Error::last_os_error()); }
    let fd = unsafe { OwnedFd::from_raw_fd(raw) };
    let length = (std::mem::offset_of!(libc::sockaddr_un, sun_path) + path.len() + 1) as libc::socklen_t;
    let result = unsafe { libc::connect(fd.as_raw_fd(), (&address as *const libc::sockaddr_un).cast(), length) };
    if result != 0 {
        let error = io::Error::last_os_error();
        // AF_UNIX backlog EAGAIN is not a successful pending connection.
        if error.raw_os_error() != Some(libc::EINPROGRESS) { return Err(error); }
        wait(fd.as_raw_fd(), libc::POLLOUT, deadline)?;
    }
    let stream = UnixStream::from(fd);
    if let Some(error) = stream.take_error()? { return Err(error); }
    stream.peer_addr()?;
    Ok(stream)
}

fn frame(stream: &mut UnixStream, request: &[u8], deadline: Instant) -> io::Result<Vec<u8>> {
    if request.is_empty() || request.len() > MAX || !request.ends_with(b"\n")
        || request[..request.len()-1].contains(&b'\n') { return Err(invalid()); }
    stream.set_nonblocking(true)?;
    let mut pending = request;
    while !pending.is_empty() {
        wait(stream.as_raw_fd(), libc::POLLOUT, deadline)?;
        match stream.write(pending) {
            Ok(0) => return Err(invalid()),
            Ok(n) => pending = &pending[n..],
            Err(e) if matches!(e.kind(), io::ErrorKind::WouldBlock | io::ErrorKind::Interrupted) => continue,
            Err(e) => return Err(e),
        }
    }
    stream.shutdown(Shutdown::Write)?;
    let mut response = Vec::new();
    let mut buffer = [0u8; 1024];
    loop {
        wait(stream.as_raw_fd(), libc::POLLIN, deadline)?;
        match stream.read(&mut buffer) {
            Ok(0) => break,
            Ok(n) => {
                if response.len()+n > MAX { return Err(invalid()); }
                response.extend_from_slice(&buffer[..n]);
            }
            Err(e) if matches!(e.kind(), io::ErrorKind::WouldBlock | io::ErrorKind::Interrupted) => continue,
            Err(e) => return Err(e),
        }
    }
    if !response.ends_with(b"\n") || response[..response.len()-1].contains(&b'\n')
        || Instant::now() >= deadline { return Err(invalid()); }
    Ok(response)
}

pub fn exchange(path: &str, request: &[u8], seconds: u64) -> io::Result<Vec<u8>> {
    if !(1..=120).contains(&seconds) || unsafe { libc::geteuid() } == 0 { return Err(invalid()); }
    let deadline = Instant::now() + Duration::from_secs(seconds);
    protected::validate(path, Kind::Socket)?;
    let mut stream = connect(path, deadline)?;
    require_root_peer(&stream)?;
    protected::validate(path, Kind::Socket)?;
    frame(&mut stream, request, deadline)
}

#[cfg(test)]
mod tests {
    use super::*;
    #[test]
    fn bounded_round_trip() {
        let (mut client, mut server) = UnixStream::pair().unwrap();
        let thread = std::thread::spawn(move || {
            let mut request = Vec::new();
            server.read_to_end(&mut request).unwrap();
            assert_eq!(request, b"request\n");
            server.write_all(b"response\n").unwrap();
        });
        assert_eq!(frame(&mut client, b"request\n", Instant::now()+Duration::from_secs(2)).unwrap(), b"response\n");
        thread.join().unwrap();
    }
    #[test]
    fn stalled_peer_times_out() {
        let (mut client, _server) = UnixStream::pair().unwrap();
        assert_eq!(frame(&mut client,b"request\n",Instant::now()+Duration::from_millis(50)).unwrap_err().kind(),io::ErrorKind::TimedOut);
    }
    #[test]
    fn oversized_response_rejected() {
        let (mut client, mut server) = UnixStream::pair().unwrap();
        let thread = std::thread::spawn(move || {
            let mut request = Vec::new();
            server.read_to_end(&mut request).unwrap();
            server.write_all(&vec![b'x'; MAX+1]).unwrap();
        });
        assert!(frame(&mut client,b"request\n",Instant::now()+Duration::from_secs(2)).is_err());
        thread.join().unwrap();
    }
    #[test]
    fn invalid_request_and_socket_refused() {
        let (mut client, _server) = UnixStream::pair().unwrap();
        assert!(frame(&mut client,b"two\nlines\n",Instant::now()+Duration::from_secs(1)).is_err());
        assert!(exchange("/tmp/untrusted.sock",b"request\n",1).is_err());
    }
}

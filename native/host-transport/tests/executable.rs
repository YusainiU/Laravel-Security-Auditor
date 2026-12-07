use std::io::Write;
use std::process::{Command, Stdio};

fn refused(args: &[&str], input: &[u8]) {
    let mut child = Command::new(env!("CARGO_BIN_EXE_security-auditor-host-transport"))
        .args(args).env_clear().stdin(Stdio::piped()).stdout(Stdio::piped())
        .stderr(Stdio::piped()).spawn().unwrap();
    // Early refusal may close stdin before the parent writes.
    let _ = child.stdin.take().unwrap().write_all(input);
    let output = child.wait_with_output().unwrap();
    assert_eq!(output.status.code(), Some(2));
    assert!(output.stdout.is_empty());
    assert!(output.stderr.is_empty());
}

#[test]
fn rejects_missing_and_extra_arguments() {
    refused(&[], b"");
    refused(&["exchange", "/tmp/controller.sock"], b"");
    refused(&["--help"], b"");
}

#[test]
fn refuses_uninstalled_executable() {
    refused(&["exchange"], b"invalid\n");
    refused(&["exchange"], &vec![b'x'; 4097]);
}

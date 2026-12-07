# Native host transport

Experimental Linux-only component of Laravel Security Auditor v0.4.0. This stage is a library, not an installed executable. It reads kernel peer credentials using SO_PEERCRED and checks the expected controller UID (root). It does not control services, open a configured controller socket or modify dependencies.

Build and test as an ordinary development user:

```bash
cargo test --manifest-path native/host-transport/Cargo.toml
cargo clippy --manifest-path native/host-transport/Cargo.toml --all-targets -- -D warnings
```

The first build resolves libc and generates Cargo.lock. Review and commit the lockfile before reproducible locked builds. Do not commit target output. No sudo or setuid is required. The tests use real kernel socket pairs but do not establish successful authentication of a separately installed controller. Later stages must test cross-UID peers and bounded transport, and install the executable under infrastructure-owned protected paths. PHP/Composer installation remains unchanged; a supported prebuilt binary may eventually remove the need for Rust on deployment hosts.

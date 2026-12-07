# Native transport (development candidate)

The Linux helper is not a standalone remediation service. Do not enable orchestration until a real infrastructure controller, durable journal, service exclusion and recovery have been validated.

Build from reviewed source using `cargo build --locked --release --manifest-path native/host-transport/Cargo.toml`. Build on a compatible target architecture and libc. Record source commit and SHA-256 of the resulting binary. A checksum alone does not authenticate a release; obtain artifacts through a trusted distribution channel. No prebuilt release is currently provided.

The eventual infrastructure administrator provisions the fixed executable /usr/local/libexec/security-auditor/host-transport as root-owned mode 0755, without setuid/setgid or file capabilities, with root-owned non-group/world-writable ancestors. The fixed socket /run/security-auditor/controller.sock must be root-owned, accessible only to the dedicated service group, with protected ancestors. The controller must authenticate the dedicated client UID via kernel credentials. Never install the Python test fixture as a controller. No web process may provision these files.

The helper runs as the dedicated non-root service identity. PHP checks the configured UID and refuses production mutation. The helper authenticates the root peer independently. No default binding or automatic installation is enabled.

## Combined integration validation

Build the disposable image using tests/fixtures/native-controller.Dockerfile and run without networking, privileged mode, host mounts or Docker socket. The image includes local Composer dependencies: use a clean development checkout with no credentials or private dependencies. Prefer a minimal Docker build context containing only the Dockerfile, fixtures, composer.json, src, vendor and compiled helper. Do not publish the test image. Remove it after validation.

The fixture proves protocol exchanges and selected refusals only. It does not stop services or establish durable exclusion. Real controller implementation and release provenance remain prerequisites.

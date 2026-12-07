# Infrastructure automation (M2, development)

The controller core and atomic journal are not deployable yet. The journal requires a protected persistent directory, a single serialized controller and trusted ancestors. It records intent before external mutation and refuses interrupted operations. It does not automatically repair an interrupted operation. The backend must supply independent evidence of exclusion and permission to release; a client request alone is insufficient.

The initial supported topology is a dedicated single Linux systemd host with dedicated application HTTP/PHP, queue and scheduler units. A real backend must prevent restart and direct admission, preserve prior service states, persist protection across reboot, verify drained cgroups, coordinate deployment and verify recovery before release. Shared services and unmanaged competing processes are unsupported.

Do not install or enable a controller or timer until these conditions are implemented and tested. No production mutation is supported. Unit tests use a fake backend and do not prove host exclusion. Run python3 -m unittest discover -s infrastructure/controller -p 'test_*.py'.

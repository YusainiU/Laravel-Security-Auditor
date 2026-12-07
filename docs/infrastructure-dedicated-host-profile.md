# Dedicated host profile (candidate)

Every competing workload must participate, including direct HTTP backend access, queue workers, schedulers and deployments. A root-owned persistent admission directory and precreated root-owned read-only workloads.lock are required. The workload wrapper takes a shared lifetime lock and checks provisioning and the persistent barrier after locking. It is not sufficient for programs that close inherited descriptors or daemonize. Such workloads need a verified supervisor and cgroup exclusion.

The controller must close admission durably, drain dedicated units, obtain an exclusive workload lock, verify empty cgroups and retain exclusion through mutation. Restart must reestablish exclusion before any claim of held state. Restoration must preserve prior states and must not proceed on a client request alone. Independent recovery verification and an atomic release protocol remain necessary.

The candidate backend is not connected to the daemon. The admission provider deliberately reports unsupported. Do not install the templates or enable mutation. The initial tests exercise simulated state transitions only; they do not prove systemd behavior.

Run the consolidated component suite with:
    PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover -s infrastructure/controller -p 'test_*.py' -v

Real host acceptance requires a disposable dedicated systemd environment, including reboot and interruption tests. Shared Apache/PHP-FPM pools and unmanaged deployment processes are not supported.

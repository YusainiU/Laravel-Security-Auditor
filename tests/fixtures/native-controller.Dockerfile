FROM ubuntu:26.04
RUN apt-get update && apt-get install -y --no-install-recommends python3 && rm -rf /var/lib/apt/lists/*
COPY native/host-transport/target/release/security-auditor-host-transport /usr/local/libexec/security-auditor/host-transport
RUN chown root:root /usr/local/libexec/security-auditor/host-transport && chmod 0755 /usr/local/libexec/security-auditor/host-transport
COPY tests/fixtures/native-controller.py tests/fixtures/native-controller-integration.py /fixtures/
ENTRYPOINT ["/usr/bin/python3","/fixtures/native-controller-integration.py"]

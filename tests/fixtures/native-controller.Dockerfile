FROM ubuntu:26.04
RUN apt-get update && apt-get install -y --no-install-recommends python3 php-cli php-mbstring php-xml && rm -rf /var/lib/apt/lists/*
COPY native/host-transport/target/release/security-auditor-host-transport /usr/local/libexec/security-auditor/host-transport
RUN chown root:root /usr/local/libexec/security-auditor/host-transport && chmod 0755 /usr/local/libexec/security-auditor/host-transport
COPY tests/fixtures/native-controller.py tests/fixtures/native-controller-integration.py /fixtures/
COPY tests/fixtures/native-php-integration.php /fixtures/
COPY composer.json /package/composer.json
COPY src /package/src
COPY vendor /package/vendor
RUN chown -R root:root /package && chmod -R a+rX,go-w /package
ENTRYPOINT ["/usr/bin/python3","/fixtures/native-controller-integration.py"]

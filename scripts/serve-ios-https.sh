#!/bin/sh
set -eu

root=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
host="$(scutil --get LocalHostName).local"
tls="$root/var/ios-tls"
port=8443

: "${HEALTH_PLANNER_BIND_ADDRESS:?Set the Mac Wi-Fi IP address.}"
: "${HEALTH_PLANNER_CLIENT_ADDRESS:?Set the iPhone Wi-Fi IP address.}"

umask 077
mkdir -p "$tls"
if [ ! -s "$tls/ca.pem" ] || [ ! -s "$tls/ca.key" ]; then
    openssl ecparam -name prime256v1 -genkey -noout -out "$tls/ca.key"
    cat > "$tls/root.cnf" <<'CONF'
[req]
prompt = no
distinguished_name = name
x509_extensions = ca

[name]
CN = Health Planner Local Development CA

[ca]
basicConstraints = critical, CA:true, pathlen:0
keyUsage = critical, keyCertSign, cRLSign
subjectKeyIdentifier = hash
CONF
    openssl req -new -x509 -sha256 -days 730 -key "$tls/ca.key" -config "$tls/root.cnf" -out "$tls/ca.pem"
fi

if [ ! -s "$tls/server.pem" ] || [ ! -s "$tls/server.key" ] ||
    [ "$(cat "$tls/host" 2>/dev/null || true)" != "$host" ] ||
    ! openssl x509 -in "$tls/server.pem" -noout -checkend 86400 >/dev/null; then
    openssl ecparam -name prime256v1 -genkey -noout -out "$tls/server.key"
    openssl req -new -sha256 -key "$tls/server.key" -subj "/CN=$host" -out "$tls/server.csr"
    cat > "$tls/server.cnf" <<CONF
basicConstraints = critical, CA:false
keyUsage = critical, digitalSignature
extendedKeyUsage = serverAuth
subjectAltName = DNS:$host
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid,issuer
CONF
    openssl x509 -req -sha256 -days 90 -in "$tls/server.csr" -CA "$tls/ca.pem" -CAkey "$tls/ca.key" \
        -CAcreateserial -extfile "$tls/server.cnf" -out "$tls/server.pem"
    printf '%s\n' "$host" > "$tls/host"
fi

# URL-safe base64 keeps the certificate free of xcconfig comment markers.
ca=$(openssl x509 -in "$tls/ca.pem" -outform der | openssl base64 -A | tr '/+' '_-')
{
    printf 'HEALTH_PLANNER_DEBUG_URL[sdk=iphoneos*] = https:/$()/%s:%s/\n' "$host" "$port"
    printf 'HEALTH_PLANNER_DEBUG_CA[sdk=iphoneos*] = %s\n' "$ca"
} > "$root/ios/HybridWeb/Debug.tls.local.xcconfig"

export HEALTH_PLANNER_PORT="$port"
export HEALTH_PLANNER_TLS_CERT="$tls/server.pem"
export HEALTH_PLANNER_TLS_KEY="$tls/server.key"
exec "$root/scripts/serve-xampp.sh" "$@"

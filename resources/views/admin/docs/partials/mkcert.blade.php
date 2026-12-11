{{-- Helyi HTTPS-tanúsítvány generálása mkcert-tel (install, fcm-social-login). A $hosts opcionális: a tanúsítvány nevei. --}}
@php($hosts = $hosts ?? 'monitoring.test "*.monitoring.test"')
<pre class="doc-code"><code class="language-bash">mkcert -install
mkcert -cert-file docker/certs/monitoring.test+11.pem \
       -key-file docker/certs/monitoring.test+11-key.pem \
       {{ $hosts }}</code></pre>

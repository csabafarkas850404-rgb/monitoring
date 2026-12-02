{{-- Helyi HTTPS-tanúsítvány generálása mkcert-tel (install, fcm-social-login). A $hosts opcionális: a tanúsítvány nevei. --}}
@php($hosts = $hosts ?? 'base-saas.test "*.base-saas.test"')
<pre class="doc-code"><code class="language-bash">mkcert -install
mkcert -cert-file docker/certs/base-saas.test+11.pem \
       -key-file docker/certs/base-saas.test+11-key.pem \
       {{ $hosts }}</code></pre>

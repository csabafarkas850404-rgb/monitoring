<?php

namespace Tests\Feature;

use App\Support\TlsCertificateInspector;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * Lásd App\Support\TlsCertificateInspector. Valódi (loopback) TLS-szervert
 * indít egy külön PHP-folyamatban, így a handshake és a tanúsítvány-olvasás
 * is a tényleges kóddal fut, külső hálózat nélkül.
 */
class TlsCertificateInspectorTest extends TestCase
{
    /** @var list<resource> */
    private array $processes = [];

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->processes as $process) {
            proc_terminate($process);
            proc_close($process);
        }

        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_it_reads_the_expiry_date_of_the_certificate_the_server_presents(): void
    {
        $port = $this->startTlsServer($this->pemWithValidity(30));
        config(['expirations.tls_connect_address' => "127.0.0.1:{$port}"]);

        $expiresAt = (new TlsCertificateInspector)->expiresAt('monitoring.test');

        $this->assertInstanceOf(CarbonImmutable::class, $expiresAt);
        $this->assertSame(now()->addDays(30)->toDateString(), $expiresAt->toDateString());
    }

    public function test_a_self_signed_certificate_for_another_name_is_accepted(): void
    {
        // Csak a lejárat kell: a CN ("localhost") nem egyezik a hosttal, mégis olvasható.
        $port = $this->startTlsServer($this->pemWithValidity(90));
        config(['expirations.tls_connect_address' => "127.0.0.1:{$port}"]);

        $this->assertNotNull((new TlsCertificateInspector)->expiresAt('totally-different.example'));
    }

    public function test_an_expired_certificate_still_returns_its_expiry_date(): void
    {
        $port = $this->startTlsServer($this->pemWithValidity(0));
        config(['expirations.tls_connect_address' => "127.0.0.1:{$port}"]);

        $expiresAt = (new TlsCertificateInspector)->expiresAt('monitoring.test');

        $this->assertNotNull($expiresAt);
        // 0 napos érvényesség: a lejárat a kiállítás pillanata, azaz nem a jövőben van.
        $this->assertLessThanOrEqual(time(), $expiresAt->getTimestamp());
    }

    public function test_an_unreachable_host_returns_null(): void
    {
        // Lezárt port a loopbacken: azonnali connection refused.
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        config(['expirations.tls_connect_address' => "127.0.0.1:{$port}"]);

        $this->assertNull((new TlsCertificateInspector)->expiresAt('monitoring.test'));
    }

    public function test_a_server_that_does_not_speak_tls_returns_null(): void
    {
        $port = $this->startServer('tcp', null);
        config(['expirations.tls_connect_address' => "127.0.0.1:{$port}"]);

        $this->assertNull((new TlsCertificateInspector)->expiresAt('monitoring.test'));
    }

    /**
     * Egy érvényes, de az adott napokkal lejáró (0: azonnal lejáró)
     * önaláírt tanúsítvány + kulcs egyetlen PEM fájlban.
     */
    private function pemWithValidity(int $days): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'localhost'], $key);
        $certificate = openssl_csr_sign($csr, null, $key, $days);

        openssl_x509_export($certificate, $certificatePem);
        openssl_pkey_export($key, $keyPem);

        $path = tempnam(sys_get_temp_dir(), 'tls-test-').'.pem';
        file_put_contents($path, $certificatePem.$keyPem);
        $this->files[] = $path;

        return $path;
    }

    private function startTlsServer(string $pemPath): int
    {
        return $this->startServer('ssl', $pemPath);
    }

    /**
     * Egy kapcsolatot kiszolgáló loopback szerver külön folyamatban; a
     * kiválasztott portot adja vissza.
     */
    private function startServer(string $scheme, ?string $pemPath): int
    {
        $code = <<<'PHP'
            [$scheme, $pem] = [$argv[1], $argv[2] ?? ''];
            $context = stream_context_create($pem !== '' ? ['ssl' => ['local_cert' => $pem, 'verify_peer' => false]] : []);
            $server = stream_socket_server("{$scheme}://127.0.0.1:0", $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
            echo substr(strrchr(stream_socket_get_name($server, false), ':'), 1), "\n";
            flush();
            $client = @stream_socket_accept($server, 10);
            if ($client) {
                if ($scheme === 'tcp') {
                    fwrite($client, "nem tls\r\n");
                } else {
                    // A handshake az accept-ben lezajlott; várjuk meg a kliens lezárását.
                    @fread($client, 1);
                }
                fclose($client);
            }
            PHP;

        $process = proc_open(
            [PHP_BINARY, '-r', $code, $scheme, (string) $pemPath],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);
        $this->processes[] = $process;

        $port = (int) trim((string) fgets($pipes[1]));
        $this->assertGreaterThan(0, $port, 'A teszt TLS-szerver nem indult el.');

        return $port;
    }
}

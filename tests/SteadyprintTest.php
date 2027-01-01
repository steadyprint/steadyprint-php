<?php

declare(strict_types=1);

namespace Steadyprint\Tests;

use PHPUnit\Framework\TestCase;
use Steadyprint\Steadyprint;
use Steadyprint\SteadyprintException;

final class SteadyprintTest extends TestCase
{
    private const PDF = [200, [], '%PDF-1.7'];

    /** @var resource */
    private $server;
    private string $folder;
    private string $address;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/steadyprint-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
        touch("$this->folder/requests");
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->address = stream_socket_get_name($socket, false);
        fclose($socket);
        $environment = ['ANSWERS' => "$this->folder/answers", 'REQUESTS' => "$this->folder/requests"] + getenv();
        $nowhere = ['file', '/dev/null', 'w'];
        $command = [PHP_BINARY, '-S', $this->address, __DIR__ . '/answers.php'];
        $this->server = proc_open($command, [1 => $nowhere, 2 => $nowhere], $pipes, null, $environment);
        for ($i = 0; $i < 100 && !@fsockopen('tcp://' . $this->address); $i++) {
            usleep(50_000);
        }
    }

    protected function tearDown(): void
    {
        proc_terminate($this->server);
        proc_close($this->server);
        array_map('unlink', glob("$this->folder/*"));
        rmdir($this->folder);
    }

    /** A client of a server that gives `$answers` in turn. */
    private function client(array $answers, int $retries = 2): Steadyprint
    {
        file_put_contents("$this->folder/answers", json_encode($answers));

        return new Steadyprint('key', "http://$this->address/v1/", $retries);
    }

    /** @return list<array<string, mixed>> What the server was sent. */
    private function requests(): array
    {
        return array_map(static fn (string $line) => json_decode($line, true), file("$this->folder/requests"));
    }

    private function failure(callable $call): SteadyprintException
    {
        try {
            $call();
        } catch (SteadyprintException $failure) {
            return $failure;
        }
        self::fail('No exception');
    }

    public function testSendsTheHtmlWithTheKeyAndGivesThePdf(): void
    {
        $result = $this->client([self::PDF])->render('<p>Blåbær</p>', variant: 'a-2b');
        self::assertSame('%PDF-1.7', $result->pdf);
        self::assertNull($result->accessibility);
        [$request] = $this->requests();
        self::assertSame(['/v1/render?variant=a-2b', 'key', '<p>Blåbær</p>'], [$request['url'], $request['key'], $request['body']]);
    }

    public function testSendsAnInvoiceAsTwoParts(): void
    {
        $this->client([self::PDF])->renderInvoice('<p>1</p>', '<x/>', 'xrechnung');
        [$request] = $this->requests();
        self::assertSame('/v1/render?invoice=xrechnung', $request['url']);
        self::assertSame(['html' => '<p>1</p>', 'xml' => '<x/>'], $request['parts']);
    }

    public function testReadsWhatTheHtmlLacks(): void
    {
        $headers = ['X-Accessibility' => 'failed', 'X-Accessibility-Findings' => 'language=1; alt=30 (2, 5, ...)'];
        $found = $this->client([[200, $headers, '%PDF']])->render('', 'ua-1')->accessibility;
        self::assertSame('failed', $found->verdict);
        self::assertSame(
            [['language', 1, []], ['alt', 30, [2, 5]]],
            array_map(static fn ($finding) => [$finding->check, $finding->count, $finding->places], $found->findings),
        );
    }

    public function testARefusalIsAnExceptionWithTheStatusAndTheFindings(): void
    {
        $headers = ['X-Accessibility' => 'failed', 'X-Accessibility-Findings' => 'title=1'];
        $client = $this->client([[422, $headers, 'lacks a title']]);
        $failure = $this->failure(static fn () => $client->render('', 'ua-1', strict: true));
        self::assertSame(422, $failure->status);
        self::assertStringContainsString('lacks a title', $failure->getMessage());
        self::assertSame('title', $failure->accessibility->findings[0]->check);
        self::assertSame(['/v1/render?variant=ua-1&strict=true'], array_column($this->requests(), 'url'));
    }

    public function testARefusalOfTheGatewayIsItsSentenceWithoutTheJsonAroundIt(): void
    {
        $sentence = 'Access denied due to invalid subscription key.';
        $others = ['', 'null', '[1]', '{"message": 1}', '{'];
        $client = $this->client([
            [401, [], json_encode(['statusCode' => 401, 'message' => $sentence])],
            ...array_map(static fn (string $body) => [400, [], $body], $others),
        ]);
        self::assertSame("401: $sentence", $this->failure(static fn () => $client->render(''))->getMessage());
        foreach ($others as $body) {
            self::assertSame("400: $body", $this->failure(static fn () => $client->render(''))->getMessage());
        }
    }

    public function testSendsAgainWhenTheServiceIsFull(): void
    {
        $full = [503, ['Retry-After' => '0'], 'full'];
        $this->client([$full, $full, self::PDF])->render('');
        self::assertCount(3, $this->requests());
    }

    public function testGivesUpAfterTheRetries(): void
    {
        $client = $this->client([[503, ['Retry-After' => '0'], 'full']], retries: 1);
        self::assertSame(503, $this->failure(static fn () => $client->render(''))->status);
        self::assertCount(2, $this->requests());
    }

    public function testDoesNotWaitForLong(): void
    {
        $client = $this->client([[429, ['Retry-After' => '3600'], 'later']]);
        self::assertSame(429, $this->failure(static fn () => $client->render(''))->status);
        self::assertCount(1, $this->requests());
    }

    /** Against a real service, when `STEADYPRINT_URL` names one. */
    public function testTheServiceTakesWhatTheClientSends(): void
    {
        $url = getenv('STEADYPRINT_URL') ?: self::markTestSkipped('STEADYPRINT_URL is not set');
        $client = new Steadyprint(getenv('STEADYPRINT_KEY') ?: 'none', $url);
        $html = '<html lang="en"><title>T</title><h1>T</h1><img src="a.png"></html>';
        self::assertStringStartsWith('%PDF-', $client->render($html)->pdf);
        $found = $client->render($html, 'ua-1')->accessibility;
        self::assertSame(['failed', 'alt', [1]], [$found->verdict, $found->findings[0]->check, $found->findings[0]->places]);
        self::assertSame(422, $this->failure(static fn () => $client->render($html, 'ua-1', strict: true))->status);
        self::assertStringStartsWith('%PDF-', $client->renderInvoice($html, '<rsm:CrossIndustryInvoice/>')->pdf);
    }
}

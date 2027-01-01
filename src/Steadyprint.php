<?php

declare(strict_types=1);

namespace Steadyprint;

/** Turns HTML into PDF. */
final class Steadyprint
{
    /** The longest wait before a retry, in seconds. An answer that asks for more is given to the caller. */
    private const LONGEST_WAIT = 30;

    /**
     * @param int $retries How many times a 429 or 503 is sent again.
     * @param int $timeout The longest one request may take, in seconds.
     */
    public function __construct(
        #[\SensitiveParameter] private readonly string $key,
        private readonly string $baseUrl = 'https://api.steadyprint.eu/v1',
        private readonly int $retries = 2,
        private readonly int $timeout = 90,
    ) {
        if ($key === '') {
            throw new \InvalidArgumentException('Steadyprint needs an API key');
        }
    }

    /**
     * Turns an HTML document, with its styles and images in it, into a PDF.
     *
     * @param string|null $variant A standard to follow, such as `a-2b` or `ua-1`. Not together with `$version`.
     * @param string|null $version The version of an ordinary PDF, such as `1.7`.
     * @param bool $strict With `ua-1` or `ua-2`: fail with status 422 when the HTML lacks what PDF/UA requires.
     *
     * @throws SteadyprintException
     */
    public function render(string $html, ?string $variant = null, ?string $version = null, bool $strict = false): Result
    {
        $query = ['variant' => $variant, 'version' => $version, 'strict' => $strict ? 'true' : null];

        return $this->send($query, $html, ['Content-Type: text/html; charset=utf-8']);
    }

    /**
     * Makes a Factur-X, ZUGFeRD or XRechnung file. The XML is carried as it is, and not checked.
     *
     * @param string $profile `minimum`, `basic-wl`, `basic`, `en16931`, `extended` or `xrechnung`.
     * @param string|null $variant `a-3a`, `a-3b` or `a-3u`; `a-3b` when it is not given.
     *
     * @throws SteadyprintException
     */
    public function renderInvoice(string $html, string $xml, string $profile = 'en16931', ?string $variant = null): Result
    {
        return $this->send(['invoice' => $profile, 'variant' => $variant], [
            'html' => new \CURLStringFile($html, 'invoice.html', 'text/html'),
            'xml' => new \CURLStringFile($xml, 'invoice.xml', 'application/xml'),
        ], []);
    }

    /**
     * Sends one request, and sends it again when the service is full or the plan's rate is reached.
     *
     * @param array<string, string|null> $query
     * @param string|array<string, \CURLStringFile> $body
     * @param list<string> $headers
     */
    private function send(array $query, string|array $body, array $headers): Result
    {
        $parameters = http_build_query($query);
        $url = rtrim($this->baseUrl, '/') . '/render' . ($parameters === '' ? '' : "?$parameters");
        for ($attempt = 0; ; $attempt++) {
            [$status, $answered, $content] = $this->post($url, $body, $headers);
            $accessibility = Accessibility::fromHeaders($answered);
            if ($status === 200) {
                return new Result($content, $accessibility);
            }
            $wait = (int) ($answered['retry-after'] ?? 1);
            $mayRetry = in_array($status, [429, 503], true) && $attempt < $this->retries;
            if (!$mayRetry || $wait > self::LONGEST_WAIT) {
                throw new SteadyprintException($status, self::message($content), $accessibility);
            }
            sleep($wait);
        }
    }

    /** The sentence in a refusal: the service answers with it as it is, the gateway before it as `{"message": ...}`. */
    private static function message(string $body): string
    {
        $answer = json_decode($body, true);
        $message = is_array($answer) ? $answer['message'] ?? null : null;

        return is_string($message) ? $message : $body;
    }

    /**
     * @param string|array<string, \CURLStringFile> $body
     * @param list<string> $headers
     *
     * @return array{int, array<string, string>, string} The status, the headers by small letters, and the body.
     */
    private function post(string $url, string|array $body, array $headers): array
    {
        $answered = [];
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [...$headers, 'X-Api-Key: ' . $this->key, 'Expect:'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$answered): int {
                [$name, $value] = explode(':', $line, 2) + [1 => ''];
                $answered[strtolower(trim($name))] = trim($value);

                return strlen($line);
            },
        ]);
        $content = curl_exec($curl);
        if ($content === false) {
            throw new SteadyprintException(0, curl_error($curl));
        }

        return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $answered, $content];
    }
}

<?php

declare(strict_types=1);

namespace ScrapeUnblocker;

use ScrapeUnblocker\Exception\ScrapeUnblockerException;

/** An image of the rendered page (screenshot()). */
final class Screenshot
{
    /**
     * @param string $data the image bytes (a binary string)
     * @param string $contentType the response's Content-Type, e.g. 'image/png'
     * @param string $format 'png' or 'jpeg', read from $contentType
     * @param int|null $width width in pixels (X-Screenshot-Width); null when not sent
     * @param int|null $height height in pixels (X-Screenshot-Height); null when not sent
     * @param bool $clipped true when a full page was taller than 16,000 px and was cut there
     * @param int|null $originStatus the target's own 404 or 410 (X-Origin-Status) when the
     *                               image shows its not-found page (billed); null otherwise
     */
    public function __construct(
        public readonly string $data,
        public readonly string $contentType,
        public readonly string $format,
        public readonly ?int $width,
        public readonly ?int $height,
        public readonly bool $clipped,
        public readonly ?int $originStatus,
        /**
         * True when the call named a sticky 'session' and the API answered it
         * through another IP than the session's (the X-Session-Changed
         * header); the session has then moved to the new IP, unless the call
         * ran in parallel over the session's limit.
         */
        public readonly bool $sessionChanged = false,
    ) {
    }

    /**
     * Build the result from an image response.
     *
     * @param array<string,string> $headers lowercase header names
     * @throws ScrapeUnblockerException when the response is not a PNG or JPEG image
     */
    public static function fromResponse(string $body, array $headers, bool $sessionChanged = false): self
    {
        $contentType = $headers['content-type'] ?? '';
        $format = self::formatOf($contentType);
        if ($format === null) {
            $got = $contentType !== '' ? $contentType : 'no Content-Type';
            throw new ScrapeUnblockerException(
                "Expected a PNG or JPEG screenshot, but the API answered with {$got}."
            );
        }

        return new self(
            $body,
            $contentType,
            $format,
            self::intHeader($headers, 'x-screenshot-width'),
            self::intHeader($headers, 'x-screenshot-height'),
            strtolower(trim($headers['x-screenshot-clipped'] ?? '')) === 'true',
            self::intHeader($headers, 'x-origin-status'),
            $sessionChanged,
        );
    }

    /**
     * Write the image to a file (e.g. 'page.png'), replacing it if it exists.
     *
     * @throws ScrapeUnblockerException when the file cannot be written
     */
    public function save(string $path): void
    {
        if (@file_put_contents($path, $this->data) === false) {
            throw new ScrapeUnblockerException("Could not write the screenshot to {$path}.");
        }
    }

    /** 'png' or 'jpeg' from a Content-Type, or null when it is neither. */
    private static function formatOf(string $contentType): ?string
    {
        $type = strtolower(trim(explode(';', $contentType, 2)[0]));

        return match ($type) {
            'image/png' => 'png',
            'image/jpeg', 'image/jpg' => 'jpeg',
            default => null,
        };
    }

    /**
     * A whole-number header, or null when it is missing or not a number.
     *
     * @param array<string,string> $headers lowercase header names
     */
    private static function intHeader(array $headers, string $name): ?int
    {
        $raw = trim($headers[$name] ?? '');

        return ctype_digit($raw) ? (int) $raw : null;
    }
}

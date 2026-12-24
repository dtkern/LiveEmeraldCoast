<?php

declare(strict_types=1);

namespace App\Services\Newsletter;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Checks that a message posted to the site really comes from our Amazon SNS
 * topic: its signing certificate is an https `sns.<region>.amazonaws.com`
 * address, its topic is ours, and its signature (SignatureVersion 1, SHA1,
 * or 2, SHA256) verifies against that certificate over the fields AWS signs,
 * in AWS's order. Certificates are fetched through the HTTP client and kept
 * for a day.
 */
final readonly class SnsMessageVerifier
{
    public const string HOST_PATTERN = '/^sns\.[a-z0-9-]+\.amazonaws\.com$/';

    /** The fields signed for each message type, in AWS's order. */
    private const array SIGNED_FIELDS = [
        'Notification' => ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'],
        'SubscriptionConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
        'UnsubscribeConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
    ];

    /** Fields that may be left out (only a Notification's Subject). */
    private const array OPTIONAL_FIELDS = ['Subject'];

    /**
     * Whether an https URL is on an SNS host.
     */
    public static function isSnsUrl(mixed $url): bool
    {
        return is_string($url)
            && parse_url($url, PHP_URL_SCHEME) === 'https'
            && preg_match(self::HOST_PATTERN, (string) parse_url($url, PHP_URL_HOST)) === 1;
    }

    /**
     * @param  array<mixed>  $message
     */
    public function verify(array $message): bool
    {
        $topic = config('lec.newsletter.sns_topic_arn');
        $type = $message['Type'] ?? null;
        $signature = $message['Signature'] ?? null;
        $algorithm = match ($message['SignatureVersion'] ?? null) {
            '1' => OPENSSL_ALGO_SHA1,
            '2' => OPENSSL_ALGO_SHA256,
            default => null,
        };

        if (! is_string($topic) || $topic === '' || ($message['TopicArn'] ?? null) !== $topic
            || ! is_string($type) || ! array_key_exists($type, self::SIGNED_FIELDS)
            || ! is_string($signature) || $algorithm === null
            || ! self::isSnsUrl($message['SigningCertURL'] ?? null)) {
            return false;
        }

        $canonical = $this->canonical($message, self::SIGNED_FIELDS[$type]);
        $decoded = base64_decode($signature, true);
        $key = $this->publicKey((string) $message['SigningCertURL']);

        return $canonical !== null && $decoded !== false && $key !== null
            && openssl_verify($canonical, $decoded, $key, $algorithm) === 1;
    }

    /**
     * "Name\nvalue\n" for each signed field; null when a required one is missing.
     *
     * @param  array<mixed>  $message
     * @param  list<string>  $fields
     */
    private function canonical(array $message, array $fields): ?string
    {
        $canonical = '';

        foreach ($fields as $field) {
            $value = $message[$field] ?? null;

            if (! is_string($value)) {
                if (in_array($field, self::OPTIONAL_FIELDS, true) && ! array_key_exists($field, $message)) {
                    continue;
                }

                return null;
            }

            $canonical .= $field."\n".$value."\n";
        }

        return $canonical;
    }

    private function publicKey(string $url): ?\OpenSSLAsymmetricKey
    {
        try {
            $pem = Cache::remember('sns-certificate:'.sha1($url), now()->addDay(), function () use ($url): string {
                return Http::timeout(10)->get($url)->throw()->body();
            });
        } catch (Throwable) {
            return null;
        }

        $key = openssl_pkey_get_public((string) $pem);

        return $key === false ? null : $key;
    }
}

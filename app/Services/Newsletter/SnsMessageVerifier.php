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

    /** The path of an SNS signing certificate. */
    public const string CERTIFICATE_PATH_PATTERN = '/^\/SimpleNotificationService-[a-f0-9]+\.pem$/';

    /** How long a certificate that could not be fetched is not asked for again. */
    public const int FAILED_FETCH_MINUTES = 5;

    /** The fields signed for each message type, in AWS's order. */
    private const array SIGNED_FIELDS = [
        'Notification' => ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'],
        'SubscriptionConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
        'UnsubscribeConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
    ];

    /** Fields that may be left out or null (only a Notification's Subject), as the AWS SDK reads them. */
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
     * Whether a URL is an SNS signing certificate: https, an SNS host, the
     * certificate's file name, nothing else.
     */
    public static function isCertificateUrl(mixed $url): bool
    {
        return self::isSnsUrl($url)
            && preg_match(self::CERTIFICATE_PATH_PATTERN, (string) parse_url((string) $url, PHP_URL_PATH)) === 1
            && parse_url((string) $url, PHP_URL_QUERY) === null
            && parse_url((string) $url, PHP_URL_FRAGMENT) === null
            && parse_url((string) $url, PHP_URL_USER) === null
            && parse_url((string) $url, PHP_URL_PORT) === null;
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
            || ! self::isCertificateUrl($message['SigningCertURL'] ?? null)) {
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
                if (in_array($field, self::OPTIONAL_FIELDS, true) && $value === null) {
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
        $cacheKey = 'sns-certificate:'.sha1($url);
        $pem = Cache::get($cacheKey);

        if (! is_string($pem)) {
            try {
                $pem = Http::timeout(10)->get($url)->throw()->body();
                Cache::put($cacheKey, $pem, now()->addDay());
            } catch (Throwable) {
                Cache::put($cacheKey, '', now()->addMinutes(self::FAILED_FETCH_MINUTES));

                return null;
            }
        }

        if ($pem === '') {
            return null;
        }

        $key = openssl_pkey_get_public($pem);

        return $key === false ? null : $key;
    }
}

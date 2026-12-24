<?php

declare(strict_types=1);

use App\Services\Newsletter\SnsMessageVerifier;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config(['lec.newsletter.sns_topic_arn' => 'arn:aws:sns:us-east-1:123456789012:lec-newsletter']);
    Http::fake(['https://sns.us-east-1.amazonaws.com/SimpleNotificationService-*' => Http::response(snsSigningKey()['pem'])]);
});

it('accepts a correctly signed notification and confirmation, version 1 and 2', function (string $fixture, string $version): void {
    expect(app(SnsMessageVerifier::class)->verify(snsMessage($fixture, ['Subject' => 'Amazon SES Email Event Notification'], $version)))->toBeTrue();
})->with(['notification', 'subscription-confirmation'])->with(['1', '2']);

it('accepts a notification without a subject', function (): void {
    expect(app(SnsMessageVerifier::class)->verify(snsMessage('notification')))->toBeTrue();
});

it('refuses a changed message, another topic, an unknown version or type, or a certificate outside amazonaws.com', function (array $overrides, bool $signAfter): void {
    $message = $signAfter ? snsMessage('notification', $overrides) : [...snsMessage('notification'), ...$overrides];

    expect(app(SnsMessageVerifier::class)->verify($message))->toBeFalse();
})->with([
    'changed message' => [['Message' => '{"eventType":"Complaint"}'], false],
    'bad signature' => [['Signature' => base64_encode('nope')], false],
    'another topic' => [['TopicArn' => 'arn:aws:sns:us-east-1:999999999999:other'], true],
    'http certificate' => [['SigningCertURL' => 'http://sns.us-east-1.amazonaws.com/SimpleNotificationService-1.pem'], true],
    'lookalike host' => [['SigningCertURL' => 'https://sns.us-east-1.amazonaws.com.evil.test/cert.pem'], true],
    'other host' => [['SigningCertURL' => 'https://evil.test/SimpleNotificationService-1.pem'], true],
    'unknown version' => [['SignatureVersion' => '3'], false],
    'unknown type' => [['Type' => 'Surprise'], true],
    'missing fields' => [['MessageId' => null], false],
]);

it('refuses everything while no topic is configured', function (): void {
    config(['lec.newsletter.sns_topic_arn' => null]);

    expect(app(SnsMessageVerifier::class)->verify(snsMessage('notification')))->toBeFalse();
});

it('refuses a certificate it cannot fetch or read', function (): void {
    Http::fake(['*' => Http::response('', 500)]);
    $message = snsMessage('notification', ['SigningCertURL' => 'https://sns.eu-west-1.amazonaws.com/SimpleNotificationService-2.pem']);

    expect(app(SnsMessageVerifier::class)->verify($message))->toBeFalse();

    Http::fake(['*' => Http::response('not a certificate')]);
    $message = snsMessage('notification', ['SigningCertURL' => 'https://sns.eu-west-2.amazonaws.com/SimpleNotificationService-3.pem']);

    expect(app(SnsMessageVerifier::class)->verify($message))->toBeFalse();
});

it('fetches the certificate once a day', function (): void {
    $verifier = app(SnsMessageVerifier::class);

    $verifier->verify(snsMessage('notification'));
    $verifier->verify(snsMessage('notification', ['MessageId' => 'another']));
    Http::assertSentCount(1);

    $this->travel(25)->hours();
    $verifier->verify(snsMessage('notification'));
    Http::assertSentCount(2);
});

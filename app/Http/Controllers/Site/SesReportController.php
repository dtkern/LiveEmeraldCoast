<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Actions\Subscriber\RecordSesEventAction;
use App\Services\Newsletter\SnsMessageVerifier;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Where Amazon SNS posts SES's reports (bounces, complaints, deliveries).
 * Every message is verified first; the topic's subscription confirms
 * itself; each notification is applied once (SNS may post it again).
 */
final readonly class SesReportController
{
    /** How long a seen MessageId is remembered. */
    private const int SEEN_DAYS = 7;

    public function __invoke(Request $request, SnsMessageVerifier $verifier, RecordSesEventAction $record): Response
    {
        $message = json_decode($request->getContent(), true);

        abort_unless(is_array($message) && $verifier->verify($message), 403);

        if ($message['Type'] === 'SubscriptionConfirmation') {
            $this->confirm($message['SubscribeURL'] ?? null);
        }

        if ($message['Type'] === 'Notification') {
            $event = json_decode((string) $message['Message'], true);

            if (is_array($event) && Cache::add('sns-message:'.$message['MessageId'], true, now()->addDays(self::SEEN_DAYS))) {
                try {
                    $record->execute($event);
                } catch (Throwable $exception) {
                    Cache::forget('sns-message:'.$message['MessageId']);

                    throw $exception;
                }
            }
        }

        return response('', 200);
    }

    private function confirm(mixed $url): void
    {
        if (! SnsMessageVerifier::isSnsUrl($url)) {
            Log::warning('SNS subscription confirmation outside amazonaws.com ignored', ['url' => $url]);

            return;
        }

        Http::timeout(10)->get((string) $url)->throw();
        Log::info('SNS subscription confirmed', ['url' => $url]);
    }
}

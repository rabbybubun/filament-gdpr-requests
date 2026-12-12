<?php

namespace Rabbybubun\FilamentGdprRequests\Services;

use Illuminate\Support\Facades\Schema;
use Rabbybubun\FilamentGdprRequests\Models\GdprConsent;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;
use Rabbybubun\FilamentGdprRequests\Support\Anonymizer;
use Rabbybubun\FilamentGdprRequests\Support\CallbackResolver;
use Throwable;

/**
 * Anonymises a subject: runs the configured `anonymize_callback`
 * (your app data), then scrubs the package's own records for that
 * email — the request itself and its consent-registry entries — so no
 * identifying data is left behind in the privacy inbox.
 *
 * Returning false / throwing from the callback marks the request
 * failed and nothing is scrubbed. Audit entries never contain the
 * original email.
 */
class GdprAnonymizer
{
    public function anonymize(GdprRequest $request, ?string $actor = null): bool
    {
        $callback = config('filament-gdpr-requests.anonymize_callback');
        $scrubOwnRecords = (bool) config('filament-gdpr-requests.anonymize.scrub_own_records', true);

        if ($callback === null && ! $scrubOwnRecords) {
            throw new \LogicException(
                'No anonymize callback configured and scrub_own_records is off. '
                .'Set filament-gdpr-requests.anonymize_callback.'
            );
        }

        if ($request->canTransitionTo(GdprRequest::STATUS_IN_PROGRESS)
            && $request->status !== GdprRequest::STATUS_IN_PROGRESS) {
            $request->markInProgress($actor);
        }

        $originalEmail = $request->email;

        try {
            $result = $callback === null
                ? true
                : CallbackResolver::resolve($callback)($originalEmail, $request);
        } catch (Throwable $e) {
            $request->recordAudit('anonymization_failed', ['error' => $e->getMessage()], $actor);
            if ($request->canTransitionTo(GdprRequest::STATUS_FAILED)) {
                $request->markFailed($actor, $e->getMessage());
            }
            throw $e;
        }

        if ($result === false) {
            $request->recordAudit('anonymization_failed', ['error' => 'Callback returned false.'], $actor);
            if ($request->canTransitionTo(GdprRequest::STATUS_FAILED)) {
                $request->markFailed($actor, 'Anonymize callback returned false.');
            }

            return false;
        }

        $scrubbed = ['requests' => 0, 'consents' => 0];
        if ($scrubOwnRecords) {
            $scrubbed = $this->scrubOwnRecords($originalEmail, $request);
        }

        $request->refresh();
        $request->recordAudit('anonymized', [
            'callback' => $callback !== null,
            'scrubbed_requests' => $scrubbed['requests'],
            'scrubbed_consents' => $scrubbed['consents'],
        ], $actor);

        if ($request->canTransitionTo(GdprRequest::STATUS_COMPLETED)) {
            $request->markCompleted($actor);
        }

        return true;
    }

    /**
     * Replace the subject email (and IP/UA/notes) on every package
     * record for that subject. Returns affected row counts.
     *
     * @return array{requests: int, consents: int}
     */
    public function scrubOwnRecords(string $email, ?GdprRequest $current = null): array
    {
        $replacement = Anonymizer::email($email, $current?->id);

        $requests = GdprRequest::withoutGlobalScopes()
            ->where('email', $email)
            ->update([
                'email' => $replacement,
                'notes' => null,
                'subject_type' => null,
                'subject_id' => null,
            ]);

        $consents = 0;
        $consentTable = (string) config('filament-gdpr-requests.consent.table', 'gdpr_consents');
        if (Schema::hasTable($consentTable)) {
            $consents = GdprConsent::withoutGlobalScopes()
                ->where('email', $email)
                ->update([
                    'email' => $replacement,
                    'ip_address' => null,
                    'user_agent' => null,
                    'subject_type' => null,
                    'subject_id' => null,
                ]);
        }

        return ['requests' => $requests, 'consents' => $consents];
    }
}

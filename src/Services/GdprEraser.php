<?php

namespace Rabbybubun\FilamentGdprRequests\Services;

use LogicException;
use Rabbybubun\FilamentGdprRequests\Models\GdprRequest;
use Rabbybubun\FilamentGdprRequests\Support\CallbackResolver;
use Throwable;

/**
 * Runs the configured erasure callback for a request.
 *
 * The callback receives (string $email, GdprRequest $request) and should
 * delete or anonymise the subject's data. Returning false, or throwing,
 * marks the request failed; anything else marks it completed.
 */
class GdprEraser
{
    public function erase(GdprRequest $request, ?string $actor = null): bool
    {
        $callback = config('filament-gdpr-requests.erasure_callback');

        if ($callback === null) {
            throw new LogicException(
                'No erasure callback configured. Set filament-gdpr-requests.erasure_callback.'
            );
        }

        if ($request->canTransitionTo(GdprRequest::STATUS_IN_PROGRESS)
            && $request->status !== GdprRequest::STATUS_IN_PROGRESS) {
            $request->markInProgress($actor);
        }

        try {
            $result = CallbackResolver::resolve($callback)($request->email, $request);
        } catch (Throwable $e) {
            $request->recordAudit('erasure_failed', ['error' => $e->getMessage()], $actor);

            if ($request->canTransitionTo(GdprRequest::STATUS_FAILED)) {
                $request->markFailed($actor, $e->getMessage());
            }

            throw $e;
        }

        if ($result === false) {
            $request->recordAudit('erasure_failed', ['error' => 'Callback returned false.'], $actor);

            if ($request->canTransitionTo(GdprRequest::STATUS_FAILED)) {
                $request->markFailed($actor, 'Erasure callback returned false.');
            }

            return false;
        }

        $request->recordAudit('erasure_completed', [], $actor);

        if ($request->canTransitionTo(GdprRequest::STATUS_COMPLETED)) {
            $request->markCompleted($actor);
        }

        return true;
    }
}

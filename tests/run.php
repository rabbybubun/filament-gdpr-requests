<?php

/**
 * Plain unit test runner — no Laravel, no PHPUnit, no vendor/ needed.
 *
 *   php tests/run.php
 *
 * Covers the framework-free model logic (status transitions, deadlines,
 * audit trail, callback resolution) that GdprRequest delegates to.
 */

declare(strict_types=1);

spl_autoload_register(function (string $class): void {
    $prefix = 'Rabbybubun\\FilamentGdprRequests\\';
    if (str_starts_with($class, $prefix)) {
        $path = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
        if (is_file($path)) {
            require $path;
        }
    }
});

use Rabbybubun\FilamentGdprRequests\Support\AuditTrail;
use Rabbybubun\FilamentGdprRequests\Support\CallbackResolver;
use Rabbybubun\FilamentGdprRequests\Support\DeadlineCalculator;
use Rabbybubun\FilamentGdprRequests\Support\StatusTransitions;

$passed = 0;
$failed = 0;

function check(string $name, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  PASS  {$name}\n";
    } else {
        $failed++;
        echo "  FAIL  {$name}\n";
    }
}

// --- Status transitions -------------------------------------------------
echo "StatusTransitions\n";
check('pending -> in_progress allowed', StatusTransitions::canTransition('pending', 'in_progress'));
check('pending -> completed allowed', StatusTransitions::canTransition('pending', 'completed'));
check('in_progress -> rejected allowed', StatusTransitions::canTransition('in_progress', 'rejected'));
check('failed -> pending (retry) allowed', StatusTransitions::canTransition('failed', 'pending'));
check('completed is terminal', ! StatusTransitions::canTransition('completed', 'pending'));
check('rejected is terminal', ! StatusTransitions::canTransition('rejected', 'in_progress'));
check('unknown status rejected', ! StatusTransitions::canTransition('pending', 'bogus'));
check('completed is not open', ! StatusTransitions::isOpen('completed'));
check('failed is open', StatusTransitions::isOpen('failed'));

try {
    StatusTransitions::assertCanTransition('completed', 'pending');
    check('assertCanTransition throws on terminal', false);
} catch (InvalidArgumentException) {
    check('assertCanTransition throws on terminal', true);
}

// --- Deadlines ----------------------------------------------------------
echo "DeadlineCalculator\n";
$requested = new DateTimeImmutable('2026-01-01 10:00:00');
check('default 30-day deadline', DeadlineCalculator::deadlineFrom($requested)->format('Y-m-d') === '2026-01-31');
check('custom 7-day deadline', DeadlineCalculator::deadlineFrom($requested, 7)->format('Y-m-d') === '2026-01-08');
check('overdue when past + open', DeadlineCalculator::isOverdue($requested, $requested->modify('+1 day'), true));
check('not overdue when closed', ! DeadlineCalculator::isOverdue($requested, $requested->modify('+1 day'), false));
check('not overdue without deadline', ! DeadlineCalculator::isOverdue(null, $requested, true));
check('due soon within window', DeadlineCalculator::isDueSoon($requested->modify('+3 days'), $requested, 7, true));
check('not due soon outside window', ! DeadlineCalculator::isDueSoon($requested->modify('+20 days'), $requested, 7, true));
check('days remaining positive', DeadlineCalculator::daysRemaining($requested->modify('+10 days'), $requested) === 10);
check('days remaining negative when overdue', DeadlineCalculator::daysRemaining($requested, $requested->modify('+4 days')) === -4);
check('days remaining null without deadline', DeadlineCalculator::daysRemaining(null, $requested) === null);

// --- Audit trail --------------------------------------------------------
echo "AuditTrail\n";
$trail = AuditTrail::append(null, 'created', ['type' => 'export'], 'admin@example.com', $requested);
$trail = AuditTrail::append($trail, 'status_changed', ['from' => 'pending', 'to' => 'completed']);
check('audit appends entries', count($trail) === 2);
check('audit keeps actor', $trail[0]['actor'] === 'admin@example.com');
check('audit keeps context', $trail[0]['context']['type'] === 'export');
check('audit timestamps ISO-8601', $trail[0]['at'] === $requested->format(DATE_ATOM));
check('last action', AuditTrail::lastAction($trail) === 'status_changed');
check('last action null when empty', AuditTrail::lastAction([]) === null);

// --- Callback resolver --------------------------------------------------
echo "CallbackResolver\n";
check('closure resolves', CallbackResolver::resolve(fn () => 42)() === 42);

$invokable = new class
{
    public function __invoke(string $email): array
    {
        return ['email' => $email];
    }
};
check('invokable instance resolves', CallbackResolver::resolve($invokable)('a@b.c')['email'] === 'a@b.c');

try {
    CallbackResolver::resolve('Nope\\MissingClass');
    check('invalid callback throws', false);
} catch (InvalidArgumentException) {
    check('invalid callback throws', true);
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);

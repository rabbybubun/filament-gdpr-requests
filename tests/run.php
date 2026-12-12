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

use Rabbybubun\FilamentGdprRequests\Support\Anonymizer;
use Rabbybubun\FilamentGdprRequests\Support\AuditTrail;
use Rabbybubun\FilamentGdprRequests\Support\ConsentState;
use Rabbybubun\FilamentGdprRequests\Support\SlaReminderPolicy;
use Rabbybubun\FilamentGdprRequests\Support\TenantContext;
use Rabbybubun\FilamentGdprRequests\Support\ZipArchiveBuilder;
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

// --- Consent registry ---------------------------------------------------
echo "ConsentState\n";
check('granted is valid', ConsentState::isValidStatus('granted'));
check('bogus consent status rejected', ! ConsentState::isValidStatus('maybe'));
check('granted can withdraw', ConsentState::canWithdraw('granted'));
check('withdrawn can re-grant', ConsentState::canGrant('withdrawn'));
$proof = ConsentState::normalizeProof([
    'source' => 'checkout', 'url' => 'https://example.com/checkout',
    'wording' => 'I agree to marketing emails', 'campaign' => 'ramadan', 'nested' => ['x'],
]);
check('proof keeps source', $proof['source'] === 'checkout');
check('proof hashes wording', ($proof['wording_hash'] ?? '') === hash('sha256', 'I agree to marketing emails'));
check('proof extras kept', ($proof['extra']['campaign'] ?? null) === 'ramadan');
check('proof drops nested', ! isset($proof['extra']['nested']));
check('effective status passes through', ConsentState::effectiveStatus('withdrawn') === 'withdrawn');
check('effective status null when unknown', ConsentState::effectiveStatus('bogus') === null);

// --- Anonymizer ---------------------------------------------------------
echo "Anonymizer\n";
check('anonymized email is example.invalid', str_ends_with(Anonymizer::email('a@b.com'), '@example.invalid'));
check('anonymized email deterministic', Anonymizer::email('a@b.com') === Anonymizer::email('A@b.com'));
check('anonymized email hides original', ! str_contains(Anonymizer::email('secret@b.com'), 'secret'));
check('ipv4 masked', Anonymizer::ip('203.0.113.87') === '203.0.113.0');
check('ipv6 masked', Anonymizer::ip('2001:db8:85a3::8a2e:370:7334') !== '2001:db8:85a3::8a2e:370:7334');
check('invalid ip null', Anonymizer::ip('not-an-ip') === null);
$scrubbed = Anonymizer::scrub([
    'id' => 7, 'email' => 'x@y.com', 'name' => 'Real Name', 'phone' => '01xxx',
    'ip_address' => '203.0.113.9', 'total_spent' => 5000, 'api_token' => 'abc',
], ['api_token']);
check('scrub email', str_ends_with($scrubbed['email'], '@example.invalid'));
check('scrub name', $scrubbed['name'] === 'Anonymized user');
check('scrub phone null', $scrubbed['phone'] === null);
check('scrub keeps statistics', $scrubbed['total_spent'] === 5000);
check('scrub extra field null', $scrubbed['api_token'] === null);

// --- SLA reminder policy ------------------------------------------------
echo "SlaReminderPolicy\n";
$now = new DateTimeImmutable('2026-01-15 09:00:00');
check('overdue level', SlaReminderPolicy::levelFor($now->modify('-2 days'), $now) === 'overdue');
check('due 1d level', SlaReminderPolicy::levelFor($now->modify('+12 hours'), $now) === 'due_1d');
check('due 3d level', SlaReminderPolicy::levelFor($now->modify('+2 days'), $now) === 'due_3d');
check('due 7d level', SlaReminderPolicy::levelFor($now->modify('+6 days'), $now) === 'due_7d');
check('no level when far away', SlaReminderPolicy::levelFor($now->modify('+20 days'), $now) === null);
check('no level when closed', SlaReminderPolicy::levelFor($now->modify('-1 day'), $now, [7, 3, 1], false) === null);
check('first reminder sent', SlaReminderPolicy::shouldRemind('due_7d', null, $now));
check('same level not repeated', ! SlaReminderPolicy::shouldRemind('due_7d', ['level' => 'due_7d', 'at' => $now->format(DATE_ATOM)], $now));
check('escalation reminded', SlaReminderPolicy::shouldRemind('due_1d', ['level' => 'due_7d', 'at' => $now->format(DATE_ATOM)], $now));
check('overdue repeats after cadence', SlaReminderPolicy::shouldRemind('overdue', ['level' => 'overdue', 'at' => $now->modify('-2 days')->format(DATE_ATOM)], $now, 1));
check('overdue not repeated same day', ! SlaReminderPolicy::shouldRemind('overdue', ['level' => 'overdue', 'at' => $now->format(DATE_ATOM)], $now, 1));

// --- ZIP archive builder ------------------------------------------------
echo "ZipArchiveBuilder\n";
$zipBytes = ZipArchiveBuilder::build([
    'manifest.json' => '{"request_id":1}',
    'sections/profile.json' => '{"name":"Test"}',
    'files/invoice.txt' => 'hello',
    '../evil.txt' => 'nope',
]);
check('zip magic bytes', str_starts_with($zipBytes, "PK\x03\x04"));
check('zip end-of-central-directory', str_contains($zipBytes, "PK\x05\x06"));
check('zip contains manifest name', str_contains($zipBytes, 'manifest.json'));
check('zip contains section name', str_contains($zipBytes, 'sections/profile.json'));
check('zip strips traversal', ! str_contains($zipBytes, '../evil.txt') && str_contains($zipBytes, 'evil.txt'));
check('checksum sha256', ZipArchiveBuilder::checksums(['a.txt' => 'hello'])['a.txt'] === hash('sha256', 'hello'));
check('sanitize name', ZipArchiveBuilder::sanitizeName('/a b/../c d.pdf') === 'a-b/c-d.pdf');
$dupes = ZipArchiveBuilder::build(['a.txt' => '1', 'a.txt' => '2']);
check('duplicate names de-duplicated build', str_starts_with($dupes, "PK\x03\x04"));

// --- Tenant context -----------------------------------------------------
echo "TenantContext\n";
TenantContext::set('tenant-42');
check('tenant context current', TenantContext::current() === 'tenant-42');
$inside = TenantContext::run(7, fn () => TenantContext::current());
check('tenant context run scopes', $inside === 7);
check('tenant context restored', TenantContext::current() === 'tenant-42');
TenantContext::clear();
check('tenant context cleared', TenantContext::current() === null);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);

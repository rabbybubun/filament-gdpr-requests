<?php

namespace Rabbybubun\FilamentGdprRequests\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rabbybubun\FilamentGdprRequests\Support\StatusTransitions;

class StatusTransitionsTest extends TestCase
{
    public function test_allowed_transitions(): void
    {
        $this->assertTrue(StatusTransitions::canTransition('pending', 'in_progress'));
        $this->assertTrue(StatusTransitions::canTransition('pending', 'completed'));
        $this->assertTrue(StatusTransitions::canTransition('failed', 'pending'));
    }

    public function test_terminal_states_cannot_transition(): void
    {
        $this->assertFalse(StatusTransitions::canTransition('completed', 'pending'));
        $this->assertFalse(StatusTransitions::canTransition('rejected', 'in_progress'));
        $this->assertTrue(StatusTransitions::isTerminal('completed'));
    }

    public function test_assert_throws_on_disallowed_transition(): void
    {
        $this->expectException(InvalidArgumentException::class);
        StatusTransitions::assertCanTransition('completed', 'pending');
    }

    public function test_open_states(): void
    {
        $this->assertTrue(StatusTransitions::isOpen('pending'));
        $this->assertTrue(StatusTransitions::isOpen('failed'));
        $this->assertFalse(StatusTransitions::isOpen('completed'));
    }
}

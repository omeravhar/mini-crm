<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProtectedEngineTest extends TestCase
{
    public function test_protected_engine_route_returns_calculated_order_price(): void
    {
        $this->postJson(route('protected-engine.test'))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'action' => 'calculate_order_price',
                'data' => [
                    'subtotal' => 220,
                    'discount_percent' => 10,
                    'discount_amount' => 22,
                    'total' => 198,
                ],
            ]);
    }

    public function test_protected_engine_route_returns_engine_validation_errors(): void
    {
        $this->postJson(route('protected-engine.test'), [
            'action' => 'lead_mutation_rules',
            'payload' => [
                'status' => 'lost',
                'closed_statuses' => ['won', 'lost'],
                'archive_reason_required_statuses' => ['lost'],
                'now' => '2026-04-18T14:30:00+03:00',
            ],
        ])
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'code' => 'archive_reason_required',
            ]);
    }
}

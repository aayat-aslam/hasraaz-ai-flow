<?php

namespace Tests\Unit\Automation;

use App\Services\Automation\AutomationNodeRunner;
use App\Services\Automation\Mapping;
use App\Services\Automation\Predicate;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class AutomationNodeRunnerTest extends TestCase
{
    public function test_multiple_conditions_can_use_and(): void
    {
        $result = Predicate::evaluate(

            [
                'total' => 1500,
                'verified' => true,
            ],

            [
                'rules_mode' => 'all',

                'rules_json' => json_encode([
                    [
                        'field' => 'total',
                        'operator' => 'gte',
                        'value' => 1000,
                    ],
                    [
                        'field' => 'verified',
                        'operator' => 'equals',
                        'value' => true,
                    ],
                ]),
            ]
        );

        $this->assertTrue($result);
    }

    public function test_multiple_conditions_can_use_or(): void
    {
        $result = Predicate::evaluate(

            ['total' => 500],

            [
                'rules_mode' => 'any',

                'rules_json' => json_encode([
                    [
                        'field' => 'total',
                        'operator' => 'gt',
                        'value' => 1000,
                    ],
                    [
                        'field' => 'total',
                        'operator' => 'equals',
                        'value' => 500,
                    ],
                ]),
            ]
        );

        $this->assertTrue($result);
    }

    public function test_switch_selects_matching_case(): void
    {
        $runner = new AutomationNodeRunner();

        $result = $runner->execute(

            [
                'type' => 'switch',

                'data' => [
                    'switch_field' => 'category',

                    'cases_json' => json_encode([
                        [
                            'id' => 'sales',
                            'value' => 'sales',
                        ],
                    ]),
                ],
            ],

            ['category' => 'sales'],

            'test-key'
        );

        $this->assertSame(
            'case-sales',
            $result->branch
        );
    }

    public function test_switch_uses_default_branch(): void
    {
        $runner = new AutomationNodeRunner();

        $result = $runner->execute(

            [
                'type' => 'switch',

                'data' => [
                    'switch_field' => 'category',

                    'cases_json' => json_encode([
                        [
                            'id' => 'sales',
                            'value' => 'sales',
                        ],
                    ]),
                ],
            ],

            ['category' => 'unknown'],

            'test-key'
        );

        $this->assertSame(
            'default',
            $result->branch
        );
    }

    public function test_loop_maps_collection_items(): void
    {
        $runner = new AutomationNodeRunner();

        $result = $runner->execute(

            [
                'type' => 'loop',

                'data' => [
                    'collection_field' => 'users',
                    'item_field' => 'id',
                    'max_items' => '10',
                ],
            ],

            [
                'users' => [
                    ['id' => 1],
                    ['id' => 2],
                ],
            ],

            'test-key'
        );

        $this->assertSame(
            [1, 2],
            $result->value
        );
    }

    public function test_loop_rejects_an_oversized_collection(): void
    {
        $this->expectException(RuntimeException::class);

        (new AutomationNodeRunner())->execute(

            [
                'type' => 'loop',

                'data' => [
                    'max_items' => '2',
                ],
            ],

            [1, 2, 3],

            'test-key'
        );
    }

    public function test_filter_preserves_matching_items(): void
    {
        $result = (new AutomationNodeRunner())->execute(

            [
                'type' => 'filter',

                'data' => [
                    'rules_json' => json_encode([
                        [
                            'field' => 'active',
                            'operator' => 'equals',
                            'value' => true,
                        ],
                    ]),
                ],
            ],

            [
                ['id' => 1, 'active' => true],
                ['id' => 2, 'active' => false],
            ],

            'test-key'
        );

        $this->assertSame(
            [
                ['id' => 1, 'active' => true],
            ],
            $result->value
        );
    }

    public function test_mapping_extracts_nested_fields(): void
    {
        $result = Mapping::apply(

            [
                'user' => [
                    'email' => 'test@example.com',
                ],
            ],

            '{"email":"user.email"}'
        );

        $this->assertSame(
            ['email' => 'test@example.com'],
            $result
        );
    }

    public function test_mapping_rejects_executable_expressions(): void
    {
        $this->expectException(
            ValidationException::class
        );

        Mapping::parse(
            '{"result":"user.email()"}'
        );
    }

    public function test_invalid_delay_is_rejected(): void
    {
        $this->expectException(
            ValidationException::class
        );

        (new AutomationNodeRunner())->execute(

            [
                'type' => 'delay',

                'data' => [
                    'seconds' => '3601',
                ],
            ],

            [],

            'test-key'
        );
    }
}

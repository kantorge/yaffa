<?php

namespace Tests\Unit\Services;

use App\Services\AiPromptBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AiPromptBuilderTest extends TestCase
{
    public function test_build_main_extraction_prompt_includes_document_text_and_custom_prompt(): void
    {
        $builder = new AiPromptBuilder();

        $prompt = $builder->buildMainExtractionPrompt(
            'Receipt total: 4.50 USD',
            ['note' => 'Prefer merchant name from header']
        );

        $this->assertStringContainsString('Receipt total: 4.50 USD', $prompt);
        $this->assertStringContainsString('Prefer merchant name from header', $prompt);
    }

    public function test_build_main_extraction_prompt_uses_expected_document_language_when_provided(): void
    {
        $builder = new AiPromptBuilder();

        $prompt = $builder->buildMainExtractionPrompt(
            'Receipt total: 4.50 USD',
            ['document_language' => 'Hungarian']
        );

        $this->assertStringContainsString('The document provided is expected to be in Hungarian.', $prompt);
        $this->assertStringNotContainsString('The language of the document may vary.', $prompt);
    }

    public function test_build_category_matching_prompt_includes_items_learning_and_categories(): void
    {
        $builder = new AiPromptBuilder();

        $prompt = $builder->buildCategoryMatchingPrompt(
            [
                0 => ['description' => 'Coffee beans', 'amount' => 12.5],
                1 => ['description' => 'Milk', 'amount' => 3.1],
            ],
            [
                0 => [
                    [
                        'category_id' => 7,
                        'description' => 'coffee',
                    ],
                ],
            ],
            "7: Food > Drinks\n8: Food > Groceries"
        );

        $this->assertStringContainsString('[0] Coffee beans', $prompt);
        $this->assertStringContainsString('Category 7: coffee', $prompt);
        $this->assertStringContainsString('[1] Milk', $prompt);
        $this->assertStringContainsString('7: Food > Drinks', $prompt);
    }

    public function test_build_category_matching_prompt_uses_expected_document_language_when_provided(): void
    {
        $builder = new AiPromptBuilder();

        $prompt = $builder->buildCategoryMatchingPrompt(
            [0 => ['description' => 'tej', 'amount' => 2.3]],
            [],
            '11: Groceries',
            'best_match',
            [],
            ['document_language' => 'Hungarian']
        );

        $this->assertStringContainsString('The document provided is expected to be in Hungarian.', $prompt);
        $this->assertStringNotContainsString('The language of the document may vary.', $prompt);
    }

    #[DataProvider('categoryMatchingModeProvider')]
    public function test_build_category_matching_prompt_contains_the_rule_of_the_matching_mode(string $mode, string $expectedRule): void
    {
        $prompt = (new AiPromptBuilder())->buildCategoryMatchingPrompt(
            [0 => ['description' => 'coffee beans', 'amount' => 12.5]],
            [],
            '7: Food > Drinks',
            $mode,
        );

        $this->assertStringContainsString($expectedRule, $prompt);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function categoryMatchingModeProvider(): array
    {
        return [
            'parent only' => ['parent_only', 'Only top-level parent categories are allowed'],
            'parent preferred' => ['parent_preferred', 'intentionally parent-oriented'],
            'child only' => ['child_only', 'Only child categories are allowed'],
            'child preferred' => ['child_preferred', 'Child categories are preferred'],
            'best match' => ['best_match', 'Choose the best semantic match'],
        ];
    }

    #[DataProvider('assetMatchingPromptProvider')]
    public function test_asset_matching_prompt_includes_candidates_and_target(string $method, string $candidates, string $target): void
    {
        $prompt = (new AiPromptBuilder())->{$method}($candidates, $target);

        $this->assertStringContainsString($candidates, $prompt);
        $this->assertStringContainsString("to be identified is: {$target}", $prompt);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function assetMatchingPromptProvider(): array
    {
        return [
            'account' => ['buildAccountMatchingPrompt', '11: Visa Card', 'visa'],
            'payee' => ['buildPayeeMatchingPrompt', '21: Coffee Shop', 'coffee shop'],
            'investment' => ['buildInvestmentMatchingPrompt', '42: Apple Inc. (AAPL)', 'AAPL'],
        ];
    }

    public function test_build_category_matching_prompt_includes_optional_category_description_and_normalizes_multiline_values(): void
    {
        $builder = new AiPromptBuilder();

        $prompt = $builder->buildCategoryMatchingPrompt(
            [0 => ['description' => 'milk', 'amount' => 2.3]],
            [],
            "11: Groceries",
            'best_match',
            [
                [
                    'id' => 11,
                    'full_name' => 'Groceries',
                    'description' => "everyday shopping\nfood and household",
                ],
                [
                    'id' => 12,
                    'full_name' => 'Transport',
                    'description' => null,
                ],
            ],
        );

        $this->assertStringContainsString('11: Groceries (description: everyday shopping | food and household)', $prompt);
        $this->assertStringContainsString('12: Transport', $prompt);
        $this->assertStringNotContainsString('12: Transport (description:', $prompt);
    }
}

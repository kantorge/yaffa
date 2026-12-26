<?php

namespace Tests\Unit\Services;

use App\Services\AiPromptBuilder;
use PHPUnit\Framework\TestCase;
use Prism\Prism\ValueObjects\Messages\AssistantMessage;
use Prism\Prism\ValueObjects\Messages\UserMessage;

class AiPromptBuilderTest extends TestCase
{
    public function test_build_main_extraction_prompt_includes_document_text_and_custom_prompt(): void
    {
        $builder = new AiPromptBuilder();

        $prompt = $builder->buildMainExtractionPrompt(
            'Receipt total: 4.50 USD',
            'Prefer merchant name from header'
        );

        $this->assertStringContainsString('Receipt total: 4.50 USD', $prompt);
        $this->assertStringContainsString('Prefer merchant name from header', $prompt);
    }

    public function test_build_main_extraction_prompt_uses_expected_document_language_when_provided(): void
    {
        $builder = new AiPromptBuilder();

        $prompt = $builder->buildMainExtractionPrompt(
            'Receipt total: 4.50 USD',
            null,
            'Hungarian'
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
            'Hungarian'
        );

        $this->assertStringContainsString('The document provided is expected to be in Hungarian.', $prompt);
        $this->assertStringNotContainsString('The language of the document may vary.', $prompt);
    }

    public function test_build_category_matching_prompt_differs_per_matching_mode(): void
    {
        $builder = new AiPromptBuilder();

        $prompts = array_map(
            fn (string $mode): string => $builder->buildCategoryMatchingPrompt(
                [0 => ['description' => 'coffee beans', 'amount' => 12.5]],
                [],
                '7: Food > Drinks',
                $mode,
            ),
            ['parent_only', 'parent_preferred', 'child_only', 'child_preferred', 'best_match'],
        );

        $this->assertCount(5, array_unique($prompts));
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

    public function test_build_prompt_message_chain_includes_history_and_current_prompt(): void
    {
        $builder = new AiPromptBuilder();

        $messages = $builder->buildPromptMessageChain('Current prompt', [
            [
                'prompt' => 'First prompt',
                'response' => 'First response',
            ],
            [
                'prompt' => 'Second prompt',
                'response' => 'Second response',
            ],
        ]);

        $this->assertCount(5, $messages);

        $this->assertInstanceOf(UserMessage::class, $messages[0]);
        /** @var UserMessage $firstUserMessage */
        $firstUserMessage = $messages[0];
        $this->assertSame('First prompt', $firstUserMessage->content);

        $this->assertInstanceOf(AssistantMessage::class, $messages[1]);
        /** @var AssistantMessage $firstAssistantMessage */
        $firstAssistantMessage = $messages[1];
        $this->assertSame('First response', $firstAssistantMessage->content);

        $this->assertInstanceOf(UserMessage::class, $messages[2]);
        /** @var UserMessage $secondUserMessage */
        $secondUserMessage = $messages[2];
        $this->assertSame('Second prompt', $secondUserMessage->content);

        $this->assertInstanceOf(AssistantMessage::class, $messages[3]);
        /** @var AssistantMessage $secondAssistantMessage */
        $secondAssistantMessage = $messages[3];
        $this->assertSame('Second response', $secondAssistantMessage->content);

        $this->assertInstanceOf(UserMessage::class, $messages[4]);
        /** @var UserMessage $currentPromptMessage */
        $currentPromptMessage = $messages[4];
        $this->assertSame('Current prompt', $currentPromptMessage->content);
    }

    public function test_build_prompt_message_chain_skips_empty_history_values(): void
    {
        $builder = new AiPromptBuilder();

        $messages = $builder->buildPromptMessageChain('Current prompt', [
            [
                'prompt' => ' ',
                'response' => "\n\t",
            ],
            [
                'prompt' => 'History prompt',
            ],
            [
                'response' => 'History response',
            ],
        ]);

        $this->assertCount(3, $messages);

        $this->assertInstanceOf(UserMessage::class, $messages[0]);
        /** @var UserMessage $historyPromptMessage */
        $historyPromptMessage = $messages[0];
        $this->assertSame('History prompt', $historyPromptMessage->content);

        $this->assertInstanceOf(AssistantMessage::class, $messages[1]);
        /** @var AssistantMessage $historyResponseMessage */
        $historyResponseMessage = $messages[1];
        $this->assertSame('History response', $historyResponseMessage->content);

        $this->assertInstanceOf(UserMessage::class, $messages[2]);
        /** @var UserMessage $currentMessage */
        $currentMessage = $messages[2];
        $this->assertSame('Current prompt', $currentMessage->content);
    }

    public function test_build_prompt_message_chain_skips_entries_with_include_in_prompt_history_false(): void
    {
        $builder = new AiPromptBuilder();

        $messages = $builder->buildPromptMessageChain('Current prompt', [
            [
                'prompt' => 'Normal prompt',
                'response' => 'Normal response',
            ],
            [
                'prompt' => 'Local audit prompt',
                'response' => 'Local audit response',
                'include_in_prompt_history' => false,
            ],
            [
                'prompt' => 'Another normal prompt',
                'response' => 'Another normal response',
            ],
        ]);

        $this->assertCount(5, $messages);

        $this->assertInstanceOf(UserMessage::class, $messages[0]);
        /** @var UserMessage $firstMessage */
        $firstMessage = $messages[0];
        $this->assertSame('Normal prompt', $firstMessage->content);

        $this->assertInstanceOf(AssistantMessage::class, $messages[1]);
        /** @var AssistantMessage $secondMessage */
        $secondMessage = $messages[1];
        $this->assertSame('Normal response', $secondMessage->content);

        $this->assertInstanceOf(UserMessage::class, $messages[2]);
        /** @var UserMessage $thirdMessage */
        $thirdMessage = $messages[2];
        $this->assertSame('Another normal prompt', $thirdMessage->content);

        $this->assertInstanceOf(AssistantMessage::class, $messages[3]);
        /** @var AssistantMessage $fourthMessage */
        $fourthMessage = $messages[3];
        $this->assertSame('Another normal response', $fourthMessage->content);

        $this->assertInstanceOf(UserMessage::class, $messages[4]);
        /** @var UserMessage $currentMessage */
        $currentMessage = $messages[4];
        $this->assertSame('Current prompt', $currentMessage->content);
    }
}

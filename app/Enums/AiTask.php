<?php

namespace App\Enums;

/**
 * What an AI provider can be assigned to, in processing order.
 */
enum AiTask: string
{
    case Ocr = 'ocr';
    case DocumentExtraction = 'document_extraction';
    case RecordMatching = 'record_matching';
    case CategoryMatching = 'category_matching';
    case ImportProfileSuggestion = 'import_profile_suggestion';

    public function label(): string
    {
        return match ($this) {
            self::Ocr => __('Read images'),
            self::DocumentExtraction => __('Extract data'),
            self::RecordMatching => __('Match records'),
            self::CategoryMatching => __('Match categories'),
            self::ImportProfileSuggestion => __('Suggest import profile'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Ocr => __('Reads the text of images. Tesseract runs on the server, so it sends no images to an AI provider.'),
            self::DocumentExtraction => __('Finds the type, date, amount, account, payee and line items in the document.'),
            self::RecordMatching => __('Finds which of your accounts, payees or investments the document refers to.'),
            self::CategoryMatching => __('Chooses a category for each line item.'),
            self::ImportProfileSuggestion => __('Suggests how to import the columns of a CSV file.'),
        };
    }
}

<?php

return [
    "ai_document_processed" => [
        "button_check_transaction" => "Check the transaction",
        "button_open_waiting" => "Open the list",
        "button_review_document" => "Review the document",
        "intro" => "A document you submitted has been read, and a draft transaction is waiting for you to review and finalize.",
        "intro_auto_recorded" => "A document you submitted was recorded automatically as a transaction. Take a quick look to confirm it is right, then mark it as checked.",
        "review_reasons" => [
            "account" => "The account could not be identified for certain.",
            "amount" => "The amount is outside the usual range for this payee.",
            "conflict" => "Its items differ from a transaction that was already recorded automatically.",
            "duplicates" => "A similar transaction or document already exists.",
            "extraction" => "Some details of the document need your confirmation.",
            "history" => "There is not enough history with this payee to record it automatically.",
            "payee" => "The payee could not be matched to one of your payees.",
            "policy" => "Automatic recording is turned off for this payee."
        ],
        "subject" => "A document is waiting for your review",
        "subject_auto_recorded" => "A transaction was recorded for you to check",
        "waiting_count" => "You have :count documents waiting for review in total.",
        "waiting_count_auto_recorded" => "You have :count automatically recorded transactions to check in total.",
        "why_review" => "Why it needs you"
    ],
    "ai_document_dismissed_non_financial" => [
        "button_open_document" => "Open the document",
        "intro" => "A document you submitted did not look like a financial record (for example a login code or a newsletter), so it was set aside and nothing was recorded.",
        "next_action_text" => "No action is needed. If it does contain a transaction, open it and reprocess it.",
        "subject" => "A document was set aside as not financial"
    ],
    "ai_document_processing_failed" => [
        "button_open_settings" => "Open AI settings",
        "button_review_reprocess" => "Open and reprocess",
        "intro" => "A document you submitted could not be processed, so no draft was created.",
        "reasons" => [
            "credentials" => "The AI provider rejected the request. Check the provider, model and credentials in your AI settings, then reprocess the document.",
            "limit" => "The usage or rate limit of your AI provider was reached. Wait a while or check your plan with the provider, then reprocess the document.",
            "other" => "The document could not be read, or the AI response was not usable. Reprocess it; a short custom prompt with a hint about the document often helps."
        ],
        "subject" => "A document could not be processed",
        "what_to_do" => "What to do"
    ],
    "ai_documents_awaiting_action" => [
        "button_review_documents" => "Review Unprocessed Documents",
        "intro" => "You have :count AI document(s) older than :days days that have not been processed yet.",
        "next_action_text" => "Old documents are removed automatically once they are finalized, automatically recorded, dismissed or marked as duplicates. All others are always kept. Review each of them, or delete the ones you no longer need. You will get this reminder daily until then.",
        "subject" => "Old AI documents are waiting for you"
    ],
    "common" => [
        "greeting" => "Dear :name,",
        "thanks" => "Thanks,"
    ],
    "document_kinds" => [
        "bank_notification" => "Bank notification",
        "invoice" => "Invoice",
        "other" => "Other document",
        "other_financial" => "Other financial document",
        "other_non_financial" => "Not financial",
        "receipt" => "Receipt"
    ],
    "google_drive_import_failed" => [
        "button_open_settings" => "Open Google Drive settings",
        "details_hint" => "The latest error is shown in your Google Drive settings until the next successful import.",
        "disabled" => "Access to the folder was denied, so the import was turned off. Make sure the folder is shared with the service account, then turn the import back on.",
        "intro" => "The import from your Google Drive folder \":folder\" failed.",
        "intro_unnamed_folder" => "The import from [your Google Drive folder](:url) failed.",
        "restart_manual" => "You started this sync by hand. If it still fails after the automatic retries, start it again from your Google Drive settings: the scheduled import may skip older files that this sync would have picked up.",
        "subject" => "Google Drive Import Failed",
        "will_retry" => "It will be retried automatically on the next scheduled run. Failures in a row so far: :count."
    ],
    "google_drive_import_success" => [
        "button_open_documents" => "Open AI Documents",
        "disposition_warning" => "The follow-up action you set (delete, move or rename) failed for :count imported file(s).",
        "disposition_warning_detail" => "The files were imported successfully, but they are unchanged in your import folder. You may want to tidy them up there yourself.",
        "failed_downloads" => "Download failures: :count",
        "folder" => "Folder: :folder",
        "folder_unnamed" => "Folder: [your Google Drive folder](:url)",
        "imported" => "Imported documents: :count",
        "intro" => "Your Google Drive import has completed successfully.",
        "next_action_text" => "The new documents are processed in the background. You will get a separate email for each one that needs your attention.",
        "next_action_text_ai_disabled" => "AI processing is turned off in your settings, so the new documents wait in the list until you turn it on.",
        "skipped_existing" => "Skipped (already imported): :count",
        "skipped_too_large" => "Skipped (too large): :count",
        "skipped_unsupported" => "Skipped (unsupported type): :count",
        "subject" => "Google Drive Import Completed"
    ],
    "labels" => [
        "document_kind" => "Document",
        "source_type" => "Received via",
        "submitted" => "Received on",
        "type" => "Transaction type"
    ],
    "transaction_types" => [
        "add_shares" => "Add shares",
        "buy" => "Buy",
        "deposit" => "Deposit",
        "dividend" => "Dividend",
        "interest" => "Interest",
        "remove_shares" => "Remove shares",
        "sell" => "Sell",
        "transfer" => "Transfer",
        "withdrawal" => "Withdrawal"
    ]
];

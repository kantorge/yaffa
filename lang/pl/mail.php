<?php

return [
    "ai_document_processed" => [
        "button_check_transaction" => "Sprawdź transakcję",
        "button_open_waiting" => "Otwórz listę",
        "button_review_document" => "Sprawdź dokument",
        "intro" => "Przesłany przez Ciebie dokument został odczytany, a projekt transakcji czeka na Twoje sprawdzenie i zatwierdzenie.",
        "intro_auto_recorded" => "Przesłany przez Ciebie dokument został automatycznie zapisany jako transakcja. Rzuć okiem, czy wszystko się zgadza, a następnie oznacz ją jako sprawdzoną.",
        "review_reasons" => [
            "account" => "Nie udało się jednoznacznie ustalić konta.",
            "amount" => "Kwota wykracza poza typowy zakres dla tego odbiorcy.",
            "conflict" => "Jego pozycje różnią się od transakcji, która została już zapisana automatycznie.",
            "duplicates" => "Podobna transakcja lub dokument już istnieje.",
            "extraction" => "Niektóre dane z dokumentu wymagają Twojego potwierdzenia.",
            "history" => "Historia z tym odbiorcą jest zbyt krótka, by zapisać transakcję automatycznie.",
            "payee" => "Nie udało się dopasować odbiorcy do żadnego z Twoich odbiorców.",
            "policy" => "Automatyczne zapisywanie jest wyłączone dla tego odbiorcy."
        ],
        "subject" => "Dokument czeka na sprawdzenie",
        "subject_auto_recorded" => "Zapisano transakcję do sprawdzenia",
        "waiting_count" => "Łącznie dokumentów oczekujących na sprawdzenie: :count.",
        "waiting_count_auto_recorded" => "Łącznie automatycznie zapisanych transakcji do sprawdzenia: :count.",
        "why_review" => "Dlaczego potrzebna jest Twoja pomoc"
    ],
    "ai_document_dismissed_non_financial" => [
        "button_open_document" => "Otwórz dokument",
        "intro" => "Przesłany przez Ciebie dokument nie wyglądał na dokument finansowy (np. kod logowania lub newsletter), więc został odłożony i nic nie zapisano.",
        "next_action_text" => "Nie musisz nic robić. Jeśli jednak zawiera transakcję, otwórz go i przetwórz ponownie.",
        "subject" => "Dokument odłożono jako niefinansowy"
    ],
    "ai_document_processing_failed" => [
        "button_open_settings" => "Otwórz ustawienia AI",
        "button_review_reprocess" => "Otwórz i przetwórz ponownie",
        "intro" => "Nie udało się przetworzyć przesłanego przez Ciebie dokumentu, więc nie utworzono projektu.",
        "reasons" => [
            "credentials" => "Dostawca AI odrzucił żądanie. Sprawdź dostawcę, model i dane uwierzytelniające w ustawieniach AI, a następnie przetwórz dokument ponownie.",
            "limit" => "Osiągnięto limit użycia lub liczby żądań u dostawcy AI. Odczekaj chwilę lub sprawdź swój plan u dostawcy, a następnie przetwórz dokument ponownie.",
            "other" => "Nie udało się odczytać dokumentu lub odpowiedź AI była nieużyteczna. Przetwórz go ponownie; często pomaga krótki własny prompt z podpowiedzią o dokumencie."
        ],
        "subject" => "Nie udało się przetworzyć dokumentu",
        "what_to_do" => "Co zrobić"
    ],
    "ai_documents_awaiting_action" => [
        "button_review_documents" => "Przejrzyj nieprzetworzone dokumenty",
        "intro" => "Masz :count dokument(ów) AI starszych niż :days dni, które nie zostały jeszcze przetworzone.",
        "next_action_text" => "Stare dokumenty są usuwane automatycznie, gdy zostaną sfinalizowane, zapisane automatycznie, odrzucone lub oznaczone jako duplikaty. Wszystkie pozostałe są zawsze zachowywane. Przejrzyj je lub usuń te, których już nie potrzebujesz. Do tego czasu będziesz codziennie otrzymywać to przypomnienie.",
        "subject" => "Stare dokumenty AI czekają na Ciebie"
    ],
    "common" => [
        "greeting" => "Witaj :name,",
        "thanks" => "Dziękujemy,"
    ],
    "document_kinds" => [
        "bank_notification" => "Powiadomienie bankowe",
        "invoice" => "Faktura",
        "other" => "Inny dokument",
        "other_financial" => "Inny dokument finansowy",
        "other_non_financial" => "Niefinansowy",
        "receipt" => "Paragon"
    ],
    "google_drive_import_failed" => [
        "button_open_settings" => "Otwórz ustawienia Google Drive",
        "details_hint" => "Ostatni błąd jest widoczny w ustawieniach Google Drive do czasu następnego udanego importu.",
        "disabled" => "Odmówiono dostępu do folderu, więc import został wyłączony. Upewnij się, że folder jest udostępniony kontu usługi, a następnie włącz import ponownie.",
        "intro" => "Import z folderu Google Drive „:folder” nie powiódł się.",
        "intro_unnamed_folder" => "Import z [Twojego folderu Google Drive](:url) nie powiódł się.",
        "restart_manual" => "Ta synchronizacja została uruchomiona ręcznie. Jeśli po automatycznych ponowieniach nadal się nie powiedzie, uruchom ją ponownie w ustawieniach Google Drive: zaplanowany import może pominąć starsze pliki, które ta synchronizacja by uwzględniła.",
        "subject" => "Import z Google Drive nie powiódł się",
        "will_retry" => "Zostanie ponowiony automatycznie przy następnym zaplanowanym uruchomieniu. Kolejne niepowodzenia do tej pory: :count."
    ],
    "google_drive_import_success" => [
        "button_open_documents" => "Otwórz dokumenty AI",
        "disposition_warning" => "Ustawiona czynność końcowa (usunięcie, przeniesienie lub zmiana nazwy) nie powiodła się. Liczba zaimportowanych plików, których to dotyczy: :count.",
        "disposition_warning_detail" => "Pliki zostały zaimportowane pomyślnie, ale pozostały bez zmian w folderze importu. Możesz uporządkować je tam samodzielnie.",
        "failed_downloads" => "Błędy pobierania: :count",
        "folder" => "Folder: :folder",
        "folder_unnamed" => "Folder: [Twój folder Google Drive](:url)",
        "imported" => "Zaimportowane dokumenty: :count",
        "intro" => "Import z Google Drive zakończył się pomyślnie.",
        "next_action_text" => "Nowe dokumenty są przetwarzane w tle. Dla każdego, który wymaga Twojej uwagi, otrzymasz osobny e-mail.",
        "next_action_text_ai_disabled" => "Przetwarzanie AI jest wyłączone w Twoich ustawieniach, więc nowe dokumenty czekają na liście, aż je włączysz.",
        "skipped_existing" => "Pominięte (już zaimportowane): :count",
        "skipped_too_large" => "Pominięte (zbyt duży plik): :count",
        "skipped_unsupported" => "Pominięte (nieobsługiwany typ): :count",
        "subject" => "Import z Google Drive zakończony"
    ],
    "labels" => [
        "document_kind" => "Dokument",
        "source_type" => "Otrzymano przez",
        "submitted" => "Otrzymano",
        "type" => "Typ transakcji"
    ],
    "transaction_types" => [
        "add_shares" => "Dodanie udziałów",
        "buy" => "Kupno",
        "deposit" => "Wpływ",
        "dividend" => "Dywidenda",
        "interest" => "Odsetki",
        "remove_shares" => "Usunięcie udziałów",
        "sell" => "Sprzedaż",
        "transfer" => "Transfer",
        "withdrawal" => "Wydatek"
    ]
];

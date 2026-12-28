<?php

return [
    "ai_document_processed" => [
        "button_check_transaction" => "Tranzakció ellenőrzése",
        "button_open_waiting" => "Lista megnyitása",
        "button_review_document" => "Dokumentum ellenőrzése",
        "intro" => "Egy általad beküldött dokumentumot feldolgoztunk, és egy tranzakciótervezet vár rá, hogy ellenőrizd és véglegesítsd.",
        "intro_auto_recorded" => "Egy általad beküldött dokumentumot automatikusan tranzakcióként rögzítettünk. Nézd meg gyorsan, hogy minden stimmel-e, majd jelöld ellenőrzöttnek.",
        "review_reasons" => [
            "account" => "A számlát nem sikerült egyértelműen azonosítani.",
            "amount" => "Az összeg eltér az ennél a partnernél megszokott tartománytól.",
            "conflict" => "A tételei eltérnek egy már automatikusan rögzített tranzakcióétól.",
            "duplicates" => "Már létezik hasonló tranzakció vagy dokumentum.",
            "extraction" => "A dokumentum néhány adatát meg kell erősítened.",
            "history" => "Ezzel a partnerrel még nincs elég előzmény az automatikus rögzítéshez.",
            "payee" => "A partnert nem sikerült egyik meglévő partneredhez sem párosítani.",
            "policy" => "Ennél a partnernél ki van kapcsolva az automatikus rögzítés."
        ],
        "subject" => "Egy dokumentum ellenőrzésre vár",
        "subject_auto_recorded" => "Automatikusan rögzített tranzakció ellenőrzésre vár",
        "waiting_count" => "Összesen :count dokumentum vár ellenőrzésre.",
        "waiting_count_auto_recorded" => "Összesen :count automatikusan rögzített tranzakció vár ellenőrzésre.",
        "why_review" => "Miért van rád szükség"
    ],
    "ai_document_dismissed_non_financial" => [
        "button_open_document" => "Dokumentum megnyitása",
        "intro" => "Egy általad beküldött dokumentum nem tűnt pénzügyi bizonylatnak (például belépési kód vagy hírlevél), ezért félretettük, és nem rögzítettünk semmit.",
        "next_action_text" => "Nincs teendőd. Ha mégis tranzakciót tartalmaz, nyisd meg, és dolgozd fel újra.",
        "subject" => "Egy dokumentumot nem pénzügyiként félretettünk"
    ],
    "ai_document_processing_failed" => [
        "button_open_settings" => "AI beállítások megnyitása",
        "button_review_reprocess" => "Megnyitás és újrafeldolgozás",
        "intro" => "Egy általad beküldött dokumentumot nem sikerült feldolgozni, ezért nem készült tervezet.",
        "reasons" => [
            "credentials" => "Az AI szolgáltató elutasította a kérést. Ellenőrizd a szolgáltatót, a modellt és a hitelesítő adatokat az AI beállításokban, majd dolgozd fel újra a dokumentumot.",
            "limit" => "Elérted az AI szolgáltató használati vagy sebességkorlátját. Várj egy kicsit, vagy ellenőrizd az előfizetésedet a szolgáltatónál, majd dolgozd fel újra a dokumentumot.",
            "other" => "A dokumentumot nem sikerült beolvasni, vagy az AI válasza nem volt használható. Dolgozd fel újra; gyakran segít egy rövid egyéni prompt a dokumentumról."
        ],
        "subject" => "Egy dokumentumot nem sikerült feldolgozni",
        "what_to_do" => "Teendő"
    ],
    "ai_documents_awaiting_action" => [
        "button_review_documents" => "Feldolgozatlan dokumentumok megtekintése",
        "intro" => "Van :count db :days napnál régebbi AI dokumentumod, amely még nincs feldolgozva.",
        "next_action_text" => "A véglegesített, automatikusan rögzített, elvetett vagy duplikátumként megjelölt régi dokumentumok automatikusan törlődnek, az összes többit viszont mindig megőrizzük. Nézd át őket, vagy töröld, amelyekre már nincs szükséged. Amíg ez nem történik meg, naponta kapsz emlékeztetőt.",
        "subject" => "Régi AI dokumentumok várnak rád"
    ],
    "common" => [
        "greeting" => "Kedves :name,",
        "thanks" => "Köszönettel,"
    ],
    "document_kinds" => [
        "bank_notification" => "Banki értesítő",
        "invoice" => "Számla",
        "other" => "Egyéb dokumentum",
        "other_financial" => "Egyéb pénzügyi dokumentum",
        "other_non_financial" => "Nem pénzügyi",
        "receipt" => "Nyugta"
    ],
    "google_drive_import_failed" => [
        "button_open_settings" => "Google Drive beállítások megnyitása",
        "details_hint" => "A legutóbbi hiba a következő sikeres importálásig látható a Google Drive beállításaidban.",
        "disabled" => "A mappához való hozzáférést megtagadták, ezért az importálást kikapcsoltuk. Ellenőrizd, hogy a mappa meg van-e osztva a szolgáltatásfiókkal, majd kapcsold vissza az importálást.",
        "intro" => "A(z) „:folder” Google Drive mappából történő importálás sikertelen volt.",
        "intro_unnamed_folder" => "[A Google Drive mappádból](:url) történő importálás sikertelen volt.",
        "restart_manual" => "Ezt a szinkronizálást kézzel indítottad. Ha az automatikus újrapróbálások után is sikertelen, indítsd el újra a Google Drive beállításokból: az ütemezett importálás kihagyhat olyan régebbi fájlokat, amelyeket ez a szinkronizálás feldolgozott volna.",
        "subject" => "Google Drive import sikertelen",
        "will_retry" => "A következő ütemezett futáskor automatikusan újrapróbáljuk. Egymást követő hibák eddig: :count."
    ],
    "google_drive_import_success" => [
        "button_open_documents" => "AI dokumentumok megnyitása",
        "disposition_warning" => "A beállított utólagos művelet (törlés, áthelyezés vagy átnevezés) :count importált fájlnál nem sikerült.",
        "disposition_warning_detail" => "A fájlok importálása sikeresen megtörtént, de változatlanul az import mappádban maradtak. Érdemes ott kézzel rendet tenned.",
        "failed_downloads" => "Letöltési hibák: :count",
        "folder" => "Mappa: :folder",
        "folder_unnamed" => "Mappa: [a Google Drive mappád](:url)",
        "imported" => "Importált dokumentumok: :count",
        "intro" => "A Google Drive import sikeresen befejeződött.",
        "next_action_text" => "Az új dokumentumokat a háttérben dolgozzuk fel. Mindegyikről, amelyikkel teendőd van, külön e-mailt kapsz.",
        "next_action_text_ai_disabled" => "Az AI feldolgozás ki van kapcsolva a beállításaidban, ezért az új dokumentumok a listában várnak, amíg be nem kapcsolod.",
        "skipped_existing" => "Kihagyva (már importálva): :count",
        "skipped_too_large" => "Kihagyva (túl nagy fájl): :count",
        "skipped_unsupported" => "Kihagyva (nem támogatott típus): :count",
        "subject" => "Google Drive import befejezve"
    ],
    "labels" => [
        "document_kind" => "Dokumentum",
        "source_type" => "Beérkezés módja",
        "submitted" => "Beérkezett",
        "type" => "Tranzakció típusa"
    ],
    "transaction_types" => [
        "add_shares" => "Részvény hozzáadása",
        "buy" => "Vétel",
        "deposit" => "Bevétel",
        "dividend" => "Osztalék",
        "interest" => "Kamat",
        "remove_shares" => "Részvény eltávolítása",
        "sell" => "Eladás",
        "transfer" => "Átvezetés",
        "withdrawal" => "Kiadás"
    ]
];

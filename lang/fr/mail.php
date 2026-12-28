<?php

return [
    "ai_document_processed" => [
        "button_check_transaction" => "Vérifier la transaction",
        "button_open_waiting" => "Ouvrir la liste",
        "button_review_document" => "Réviser le document",
        "intro" => "Un document que vous avez envoyé a été lu, et un brouillon de transaction attend votre révision et votre validation.",
        "intro_auto_recorded" => "Un document que vous avez envoyé a été enregistré automatiquement comme transaction. Jetez-y un œil pour confirmer qu'il est correct, puis marquez-le comme vérifié.",
        "review_reasons" => [
            "account" => "Le compte n'a pas pu être identifié avec certitude.",
            "amount" => "Le montant sort de la fourchette habituelle pour ce bénéficiaire.",
            "conflict" => "Ses articles diffèrent d'une transaction déjà enregistrée automatiquement.",
            "duplicates" => "Une transaction ou un document similaire existe déjà.",
            "extraction" => "Certains détails du document doivent être confirmés par vous.",
            "history" => "L'historique avec ce bénéficiaire est insuffisant pour un enregistrement automatique.",
            "payee" => "Le bénéficiaire n'a pu être associé à aucun de vos bénéficiaires.",
            "policy" => "L'enregistrement automatique est désactivé pour ce bénéficiaire."
        ],
        "subject" => "Un document attend votre révision",
        "subject_auto_recorded" => "Une transaction a été enregistrée, à vérifier",
        "waiting_count" => "Vous avez :count documents en attente de révision au total.",
        "waiting_count_auto_recorded" => "Vous avez :count transactions enregistrées automatiquement à vérifier au total.",
        "why_review" => "Pourquoi votre aide est nécessaire"
    ],
    "ai_document_dismissed_non_financial" => [
        "button_open_document" => "Ouvrir le document",
        "intro" => "Un document que vous avez envoyé ne ressemblait pas à un document financier (par exemple un code de connexion ou une newsletter) ; il a donc été écarté et rien n'a été enregistré.",
        "next_action_text" => "Aucune action n'est nécessaire. S'il contient bien une transaction, ouvrez-le et retraitez-le.",
        "subject" => "Un document a été écarté comme non financier"
    ],
    "ai_document_processing_failed" => [
        "button_open_settings" => "Ouvrir les paramètres IA",
        "button_review_reprocess" => "Ouvrir et retraiter",
        "intro" => "Un document que vous avez envoyé n'a pas pu être traité ; aucun brouillon n'a été créé.",
        "reasons" => [
            "credentials" => "Le fournisseur IA a refusé la requête. Vérifiez le fournisseur, le modèle et les identifiants dans vos paramètres IA, puis retraitez le document.",
            "limit" => "La limite d'utilisation ou de débit de votre fournisseur IA a été atteinte. Patientez un moment ou vérifiez votre forfait auprès du fournisseur, puis retraitez le document.",
            "other" => "Le document n'a pas pu être lu, ou la réponse de l'IA était inutilisable. Retraitez-le ; une courte instruction personnalisée décrivant le document aide souvent."
        ],
        "subject" => "Un document n'a pas pu être traité",
        "what_to_do" => "Que faire"
    ],
    "ai_documents_awaiting_action" => [
        "button_review_documents" => "Examiner les documents non traités",
        "intro" => "Vous avez :count document(s) IA datant de plus de :days jours qui n'ont pas encore été traités.",
        "next_action_text" => "Les anciens documents sont supprimés automatiquement une fois finalisés, enregistrés automatiquement, écartés ou marqués comme doublons. Tous les autres sont toujours conservés. Examinez-les ou supprimez ceux dont vous n'avez plus besoin. Vous recevrez ce rappel chaque jour jusque-là.",
        "subject" => "D'anciens documents IA vous attendent"
    ],
    "common" => [
        "greeting" => "Bonjour :name,",
        "thanks" => "Merci,"
    ],
    "document_kinds" => [
        "bank_notification" => "Notification bancaire",
        "invoice" => "Facture",
        "other" => "Autre document",
        "other_financial" => "Autre document financier",
        "other_non_financial" => "Non financier",
        "receipt" => "Reçu"
    ],
    "google_drive_import_failed" => [
        "button_open_settings" => "Ouvrir les paramètres Google Drive",
        "details_hint" => "La dernière erreur est affichée dans vos paramètres Google Drive jusqu'au prochain import réussi.",
        "disabled" => "L'accès au dossier a été refusé, l'import a donc été désactivé. Vérifiez que le dossier est partagé avec le compte de service, puis réactivez l'import.",
        "intro" => "L'import depuis votre dossier Google Drive « :folder » a échoué.",
        "intro_unnamed_folder" => "L'import depuis [votre dossier Google Drive](:url) a échoué.",
        "restart_manual" => "Vous avez lancé cette synchronisation manuellement. Si elle échoue encore après les nouvelles tentatives automatiques, relancez-la depuis vos paramètres Google Drive : l'import planifié peut ignorer des fichiers plus anciens que cette synchronisation aurait pris en compte.",
        "subject" => "Échec de l'import Google Drive",
        "will_retry" => "Il sera retenté automatiquement lors de la prochaine exécution planifiée. Échecs consécutifs jusqu'ici : :count."
    ],
    "google_drive_import_success" => [
        "button_open_documents" => "Ouvrir les documents IA",
        "disposition_warning" => "L'action de suivi que vous avez définie (supprimer, déplacer ou renommer) a échoué pour :count fichier(s) importé(s).",
        "disposition_warning_detail" => "Les fichiers ont été importés avec succès, mais ils sont restés inchangés dans votre dossier d'importation. Vous pouvez y faire le rangement vous-même.",
        "failed_downloads" => "Échecs de téléchargement : :count",
        "folder" => "Dossier : :folder",
        "folder_unnamed" => "Dossier : [votre dossier Google Drive](:url)",
        "imported" => "Documents importés : :count",
        "intro" => "Votre import Google Drive est terminé avec succès.",
        "next_action_text" => "Les nouveaux documents sont traités en arrière-plan. Vous recevrez un e-mail distinct pour chacun de ceux qui nécessitent votre attention.",
        "next_action_text_ai_disabled" => "Le traitement IA est désactivé dans vos paramètres ; les nouveaux documents restent en attente dans la liste jusqu'à ce que vous l'activiez.",
        "skipped_existing" => "Ignorés (déjà importés) : :count",
        "skipped_too_large" => "Ignorés (trop volumineux) : :count",
        "skipped_unsupported" => "Ignorés (type non pris en charge) : :count",
        "subject" => "Import Google Drive terminé"
    ],
    "labels" => [
        "document_kind" => "Document",
        "source_type" => "Reçu via",
        "submitted" => "Reçu le",
        "type" => "Type de transaction"
    ],
    "transaction_types" => [
        "add_shares" => "Ajouter des actions",
        "buy" => "Achat",
        "deposit" => "Dépôt",
        "dividend" => "Dividende",
        "interest" => "Intérêt",
        "remove_shares" => "Retirer des actions",
        "sell" => "Vente",
        "transfer" => "Transfert",
        "withdrawal" => "Retrait"
    ]
];

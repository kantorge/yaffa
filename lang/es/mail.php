<?php

return [
    "ai_document_processed" => [
        "button_check_transaction" => "Comprobar la transacción",
        "button_open_waiting" => "Abrir la lista",
        "button_review_document" => "Revisar el documento",
        "intro" => "Se ha leído un documento que enviaste y hay un borrador de transacción esperando a que lo revises y lo finalices.",
        "intro_auto_recorded" => "Un documento que enviaste se registró automáticamente como transacción. Échale un vistazo para confirmar que es correcta y márcala como comprobada.",
        "review_reasons" => [
            "account" => "No se pudo identificar la cuenta con certeza.",
            "amount" => "El importe está fuera del rango habitual de este beneficiario.",
            "conflict" => "Sus conceptos difieren de una transacción que ya se registró automáticamente.",
            "duplicates" => "Ya existe una transacción o un documento similar.",
            "extraction" => "Algunos detalles del documento necesitan tu confirmación.",
            "history" => "No hay suficiente historial con este beneficiario para registrarlo automáticamente.",
            "payee" => "No se pudo asociar el beneficiario con ninguno de los tuyos.",
            "policy" => "El registro automático está desactivado para este beneficiario."
        ],
        "subject" => "Un documento espera tu revisión",
        "subject_auto_recorded" => "Se registró una transacción para que la compruebes",
        "waiting_count" => "Tienes :count documentos en total esperando revisión.",
        "waiting_count_auto_recorded" => "Tienes :count transacciones registradas automáticamente en total por comprobar.",
        "why_review" => "Por qué requiere tu atención"
    ],
    "ai_document_dismissed_non_financial" => [
        "button_open_document" => "Abrir el documento",
        "intro" => "Un documento que enviaste no parecía un registro financiero (por ejemplo, era un código de acceso o un boletín), así que se apartó y no se registró nada.",
        "next_action_text" => "No tienes que hacer nada. Si contiene una transacción, ábrelo y vuelve a procesarlo.",
        "subject" => "Se apartó un documento por no ser financiero"
    ],
    "ai_document_processing_failed" => [
        "button_open_settings" => "Abrir configuración de IA",
        "button_review_reprocess" => "Abrir y volver a procesar",
        "intro" => "No se pudo procesar un documento que enviaste, así que no se creó ningún borrador.",
        "reasons" => [
            "credentials" => "El proveedor de IA rechazó la solicitud. Comprueba el proveedor, el modelo y las credenciales en tu configuración de IA y vuelve a procesar el documento.",
            "limit" => "Se alcanzó el límite de uso o de solicitudes de tu proveedor de IA. Espera un rato o consulta tu plan con el proveedor y vuelve a procesar el documento.",
            "other" => "No se pudo leer el documento o la respuesta de la IA no era utilizable. Vuelve a procesarlo; una breve instrucción personalizada con una indicación sobre el documento suele ayudar."
        ],
        "subject" => "No se pudo procesar un documento",
        "what_to_do" => "Qué hacer"
    ],
    "ai_documents_awaiting_action" => [
        "button_review_documents" => "Revisar documentos sin procesar",
        "intro" => "Tienes :count documento(s) de IA con más de :days días que aún no se han procesado.",
        "next_action_text" => "Los documentos antiguos se eliminan automáticamente una vez finalizados, registrados automáticamente, descartados o marcados como duplicados. Todos los demás se conservan siempre. Revisa cada uno de ellos o elimina los que ya no necesites. Recibirás este recordatorio a diario hasta entonces.",
        "subject" => "Tienes documentos de IA antiguos pendientes"
    ],
    "common" => [
        "greeting" => "Hola, :name:",
        "thanks" => "Gracias,"
    ],
    "document_kinds" => [
        "bank_notification" => "Notificación bancaria",
        "invoice" => "Factura",
        "other" => "Otro documento",
        "other_financial" => "Otro documento financiero",
        "other_non_financial" => "No financiero",
        "receipt" => "Recibo"
    ],
    "google_drive_import_failed" => [
        "button_open_settings" => "Abrir configuración de Google Drive",
        "details_hint" => "El último error se muestra en tu configuración de Google Drive hasta la próxima importación correcta.",
        "disabled" => "Se denegó el acceso a la carpeta, así que la importación se desactivó. Comprueba que la carpeta esté compartida con la cuenta de servicio y vuelve a activar la importación.",
        "intro" => "Falló la importación desde tu carpeta de Google Drive \":folder\".",
        "intro_unnamed_folder" => "Falló la importación desde [tu carpeta de Google Drive](:url).",
        "restart_manual" => "Iniciaste esta sincronización manualmente. Si sigue fallando tras los reintentos automáticos, vuelve a iniciarla desde tu configuración de Google Drive: la importación programada puede omitir archivos más antiguos que esta sincronización habría incluido.",
        "subject" => "Falló la importación de Google Drive",
        "will_retry" => "Se volverá a intentar automáticamente en la próxima ejecución programada. Fallos seguidos hasta ahora: :count."
    ],
    "google_drive_import_success" => [
        "button_open_documents" => "Abrir documentos de IA",
        "disposition_warning" => "La acción posterior que definiste (eliminar, mover o renombrar) falló en :count archivo(s) importado(s).",
        "disposition_warning_detail" => "Los archivos se importaron correctamente, pero siguen sin cambios en tu carpeta de importación. Quizá quieras ordenarlos allí manualmente.",
        "failed_downloads" => "Descargas fallidas: :count",
        "folder" => "Carpeta: :folder",
        "folder_unnamed" => "Carpeta: [tu carpeta de Google Drive](:url)",
        "imported" => "Documentos importados: :count",
        "intro" => "Tu importación de Google Drive se completó correctamente.",
        "next_action_text" => "Los nuevos documentos se procesan en segundo plano. Recibirás un correo por cada uno que necesite tu atención.",
        "next_action_text_ai_disabled" => "El procesamiento con IA está desactivado en tu configuración, así que los nuevos documentos esperarán en la lista hasta que lo actives.",
        "skipped_existing" => "Omitidos (ya importados): :count",
        "skipped_too_large" => "Omitidos (demasiado grandes): :count",
        "skipped_unsupported" => "Omitidos (tipo no admitido): :count",
        "subject" => "Importación de Google Drive completada"
    ],
    "labels" => [
        "document_kind" => "Documento",
        "source_type" => "Recibido por",
        "submitted" => "Recibido el",
        "type" => "Tipo de transacción"
    ],
    "transaction_types" => [
        "add_shares" => "Agregar participaciones",
        "buy" => "Compra",
        "deposit" => "Depósito",
        "dividend" => "Dividendo",
        "interest" => "Intereses",
        "remove_shares" => "Quitar participaciones",
        "sell" => "Venta",
        "transfer" => "Transferencia",
        "withdrawal" => "Retiro"
    ]
];

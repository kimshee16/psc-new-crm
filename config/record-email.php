<?php

return [
    'mailer' => env('RECORD_EMAIL_MAILER'),

    'templates' => [
        'Record update' => [
            'subject' => 'Update on {record_reference}',
            'body' => "Hi {recipient_name},\n\nI’m writing with an update on {record_reference}.\n\nKind regards,\n{sender_name}",
        ],
        'Follow-up' => [
            'subject' => 'Following up on {record_reference}',
            'body' => "Hi {recipient_name},\n\nI’m following up on {record_reference}.\n\nKind regards,\n{sender_name}",
        ],
    ],
];

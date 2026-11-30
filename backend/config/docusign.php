<?php

return [
    'integration_key' => env('DOCUSIGN_INTEGRATION_KEY', ''),
    'user_id' => env('DOCUSIGN_USER_ID', ''),
    'account_id' => env('DOCUSIGN_ACCOUNT_ID', ''),
    'rsa_private_key' => env('DOCUSIGN_RSA_PRIVATE_KEY', ''),
    'base_path' => env('DOCUSIGN_BASE_PATH', 'https://demo.docusign.net/restapi'),
    'auth_server' => env('DOCUSIGN_AUTH_SERVER', 'account-d.docusign.com'),
];

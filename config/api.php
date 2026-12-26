<?php

return [
    'guest_token_rate_limit' => (int) env('API_GUEST_TOKEN_RATE_LIMIT', 10),
    'account_auth_rate_limit' => (int) env('API_ACCOUNT_AUTH_RATE_LIMIT', 5),
];

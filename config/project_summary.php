<?php

return [
    'enabled' => env('PROJECT_SUMMARY_ENABLED', false),
    'endpoint' => env('PROJECT_SUMMARY_ENDPOINT'),
    'model' => env('PROJECT_SUMMARY_MODEL'),
    'connect_timeout' => env('PROJECT_SUMMARY_CONNECT_TIMEOUT', 30),
    'max_input_bytes' => env('PROJECT_SUMMARY_MAX_INPUT_BYTES', 65536),
    'max_output_bytes' => env('PROJECT_SUMMARY_MAX_OUTPUT_BYTES', 8192),
    'max_output_tokens' => env('PROJECT_SUMMARY_MAX_OUTPUT_TOKENS', 512),
];
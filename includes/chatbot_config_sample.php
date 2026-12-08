<?php
// includes/chatbot_config_sample.php - FAQ chatbot settings (placeholder key only).
// Copy this file to includes/chatbot_config.php and paste the real key there (that file is git-ignored).

return [
    'api_key'  => getenv('GEMINI_API_KEY') ?: 'PASTE_YOUR_GEMINI_API_KEY_HERE',
    'model'    => 'gemini-3.5-flash',
    'thinking' => 'LOW',   // LOW = fast. Set to '' to skip thinkingConfig entirely.
    'max_chars' => 300,    // max length of a typed question
    'ai_per_session' => 12, // AI answers per session per 10 minutes
    'ai_per_ip'      => 60, // AI answers per IP per 10 minutes (shared school Wi-Fi friendly)
];

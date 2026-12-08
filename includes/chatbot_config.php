<?php
// includes/chatbot_config.php - FAQ chatbot settings.
// Keep this file OUT of git (add it to .gitignore). The key never reaches the browser.
// Get a free key at https://aistudio.google.com/apikey

return [
    'api_key'  => getenv('GEMINI_API_KEY') ?: 'AQ.Ab8RN6JRkuyN3I5bbX5YPOa-FXQ58IG27XwNNgConPbnUULxdQ',
    // Google's docs now say gemini-3.5-flash auto-routes to gemini-3.6-flash. Swap the name here if you want.
    'model'    => 'gemini-3.5-flash',
    'thinking' => 'LOW',   // LOW = fast. Set to '' to skip thinkingConfig entirely.
    'max_chars' => 300,    // max length of a typed question
    'ai_per_session' => 12, // AI answers per session per 10 minutes
    'ai_per_ip'      => 60, // AI answers per IP per 10 minutes (shared school Wi-Fi friendly)
];

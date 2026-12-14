<?php

return [
    'timeout' => env('TTS_TIMEOUT', 120),

    // Provider teks-ke-suara:
    // - 'edge'         : GRATIS, tanpa API key, suara perempuan id-ID-GadisNeural (disarankan)
    // - 'google_cloud' : resmi/berbayar, butuh GOOGLE_CLOUD_TTS_KEY
    // - 'google'       : endpoint tw-ob nonresmi, suara laki-laki (fallback terakhir)
    'provider' => env('TTS_PROVIDER', 'edge'),

    // Opsi khusus Google Translate TTS (endpoint tidak resmi).
    // Endpoint ini hanya punya satu suara per bahasa (tl=id = laki-laki) dan
    // mengabaikan parameter gender/voice, jadi dipakai sebagai fallback.
    'google' => [
        'url' => env('GOOGLE_TTS_URL', 'https://translate.google.com/translate_tts'),
        'max_chars' => 180,
        'ide_chars' => 150,
    ],

    // Google Cloud Text-to-Speech (resmi, berbayar). Berbeda dengan endpoint
    // translate_tts, provider ini bisa memilih suara eksplisit. id-ID-Wavenet-A
    // adalah suara perempuan Bahasa Indonesia; id-ID-Wavenet-B adalah laki-laki.
    'google_cloud' => [
        'url' => env('GOOGLE_CLOUD_TTS_URL', 'https://texttospeech.googleapis.com/v1/text:synthesize'),
        'key' => env('GOOGLE_CLOUD_TTS_KEY'),
        'language_code' => env('GOOGLE_CLOUD_TTS_LANGUAGE', 'id-ID'),
        'voice_name' => env('GOOGLE_CLOUD_TTS_VOICE', 'id-ID-Wavenet-A'),
        'ssml_gender' => env('GOOGLE_CLOUD_TTS_GENDER', 'FEMALE'),
        'audio_encoding' => 'MP3',
        'speaking_rate' => (float) env('GOOGLE_CLOUD_TTS_RATE', 1.0),
        'max_chars' => (int) env('GOOGLE_CLOUD_TTS_MAX_CHARS', 4500),
    ],

    // Microsoft Edge TTS (gratis, tanpa API key/billing). Voice id-ID-GadisNeural
    // adalah suara perempuan Bahasa Indonesia; ArdiNeural adalah yang laki-laki.
    // Membutuhkan Python + paket `edge-tts>=7.4` (token Sec-MS-GEC v2).
    'edge' => [
        'python' => env('EDGE_TTS_PYTHON', 'python'),
        'voice' => env('EDGE_TTS_VOICE', 'id-ID-GadisNeural'),
        'rate' => env('EDGE_TTS_RATE', '+0%'),
        'max_chars' => (int) env('EDGE_TTS_MAX_CHARS', 2000),
        'concurrency' => (int) env('EDGE_TTS_CONCURRENCY', 6),
    ],
];

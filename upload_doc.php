<?php
// ================================================
// Outil d'Extraction de Texte Manuscrit
// ================================================

// Autoriser CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=utf-8");

// Configuration API Gemini
define('GEMINI_API_KEY', 'AIzaSyBmzL0ozKE-fbye5l3X4qOZINo3SXiTF3M');
define('GEMINI_MODEL', 'gemini-3-flash-preview');
define('GEMINI_API_URL', 'https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_MODEL . ':generateContent');

// Vérification de la méthode HTTP
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "error" => "Méthode non autorisée. Seul POST est accepté."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ================================================
// Récupération des paramètres
// ================================================

// Récupérer le fichier uploadé
$uploadedFile = null;
foreach ($_FILES as $key => $file) {
    if ($file['error'] === UPLOAD_ERR_OK) {
        $uploadedFile = $file;
        break;
    }
}

if (!$uploadedFile) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "error" => "Aucun fichier valide n'a été uploadé."
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Récupérer les paramètres POST
$textLang = isset($_POST['textlang']) ? $_POST['textlang'] : 'automatic';
$finalLang = isset($_POST['finallang']) ? $_POST['finallang'] : 'no_translation';

// Déterminer si traduction est nécessaire
$translate = ($textLang !== 'automatic' && $finalLang !== 'no_translation' && $textLang !== $finalLang);

// ================================================
// Définition des langues supportées
// ================================================

$supportedLanguages = [
    'automatic' => ['name' => 'Détection automatique', 'gemini_name' => 'auto'],
    'no_translation' => ['name' => 'Sans traduction', 'gemini_name' => 'none'],
    'ar' => ['name' => 'Arabe', 'gemini_name' => 'arabic'],
    'fr' => ['name' => 'Français', 'gemini_name' => 'french'],
    'en' => ['name' => 'Anglais', 'gemini_name' => 'english'],
    'es' => ['name' => 'Espagnol', 'gemini_name' => 'spanish'],
    'de' => ['name' => 'Allemand', 'gemini_name' => 'german'],
    'it' => ['name' => 'Italien', 'gemini_name' => 'italian'],
    'pt' => ['name' => 'Portugais', 'gemini_name' => 'portuguese'],
    'ru' => ['name' => 'Russe', 'gemini_name' => 'russian'],
    'zh' => ['name' => 'Chinois', 'gemini_name' => 'chinese'],
    'ja' => ['name' => 'Japonais', 'gemini_name' => 'japanese'],
    'ko' => ['name' => 'Coréen', 'gemini_name' => 'korean'],
    'hi' => ['name' => 'Hindi', 'gemini_name' => 'hindi'],
    'tr' => ['name' => 'Turc', 'gemini_name' => 'turkish'],
    'nl' => ['name' => 'Néerlandais', 'gemini_name' => 'dutch'],
    'pl' => ['name' => 'Polonais', 'gemini_name' => 'polish']
];

// Vérification des langues
if (!isset($supportedLanguages[$textLang])) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "error" => "Langue source non supportée. Langues supportées: " . implode(', ', array_keys($supportedLanguages))
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($supportedLanguages[$finalLang])) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "error" => "Langue cible non supportée. Langues supportées: " . implode(', ', array_keys($supportedLanguages))
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ================================================
// Fonctions utilitaires
// ================================================

/**
 * Convertit un fichier en base64
 */
function fileToBase64($filePath) {
    $content = file_get_contents($filePath);
    return base64_encode($content);
}

/**
 * Détermine le MIME type du fichier
 */
function getMimeType($filePath) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $filePath);
    finfo_close($finfo);
    
    // Forcer PDF ou image
    if (strpos($mimeType, 'pdf') !== false) {
        return 'application/pdf';
    }
    if (strpos($mimeType, 'image') !== false) {
        return $mimeType;
    }
    
    // Détection par extension
    $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $mimeMap = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'bmp' => 'image/bmp',
        'webp' => 'image/webp',
        'tiff' => 'image/tiff',
        'pdf' => 'application/pdf'
    ];
    
    return $mimeMap[$extension] ?? 'application/octet-stream';
}

/**
 * Génère le prompt selon les langues choisies
 */
function generatePrompt($textLang, $finalLang, $translate, $supportedLanguages) {
    $textLangName = $supportedLanguages[$textLang]['name'];
    $finalLangName = $supportedLanguages[$finalLang]['name'];
    
    if ($textLang === 'automatic') {
        // Mode détection automatique
        $prompt = <<<PROMPT
Tu es un expert en reconnaissance de l'écriture manuscrite (OCR avancé) avec détection automatique de langue.

ANALYSE DU DOCUMENT :
- Le document contient de l'écriture manuscrite dans une langue inconnue.
- Détecte automatiquement la langue du texte.
- Extrais TOUT le texte visible, y compris les chiffres, symboles et ponctuation.
- Sois précis et fidèle au texte original.

INSTRUCTIONS SPÉCIFIQUES :
1. Identifie d'abord la langue du document (français, anglais, arabe, espagnol, etc.)
2. Lis attentivement chaque mot et chaque phrase dans la langue détectée
3. Respecte la structure originale (paragraphes, listes, sauts de ligne)
4. Note les parties illisibles ou floues
5. Identifie les sections principales si pertinent

FORMAT DE RÉPONSE :
Retourne un JSON avec cette structure EXACTE :

{
    "metadata": {
        "timestamp": "date ISO",
        "requestId": "UUID",
        "documentType": "handwritten",
        "detectedLanguage": {
            "code": "code_langue_detectée",
            "name": "Nom langue détectée",
            "confidence": 0.95
        },
        "translationApplied": false,
        "processingTimeMs": 0
    },
    "extraction": {
        "fullText": "texte complet ici",
        "confidenceScore": 0.95,
        "readability": "high|medium|low",
        "sections": [
            {
                "sectionNumber": 1,
                "content": "contenu de la section",
                "confidence": 0.95
            }
        ],
        "unreadableParts": [
            {
                "location": "description de l'emplacement",
                "reason": "flou, illisible, etc."
            }
        ],
        "detectedElements": {
            "textBlocks": 0,
            "signatures": 0,
            "dates": [],
            "numbers": [],
            "names": []
        }
    }
}

RÈGLES :
- Retourne UNIQUEMENT le JSON, sans texte explicatif
- Si le texte est illisible, indique "PARTIE ILLISIBLE" dans fullText
- Confidence entre 0 et 1
- Readability: high (>0.8), medium (0.5-0.8), low (<0.5)
- detectedLanguage.code doit être un code ISO valide (fr, en, ar, es, de, etc.)
PROMPT;
        return $prompt;
    }
    
    if ($finalLang === 'no_translation') {
        // Mode extraction seule sans traduction
        $prompt = <<<PROMPT
Tu es un expert en reconnaissance de l'écriture manuscrite (OCR avancé).

ANALYSE DU DOCUMENT :
- Le document contient de l'écriture manuscrite en {$textLangName}.
- Extrais TOUT le texte visible, y compris les chiffres, symboles et ponctuation.
- Sois précis et fidèle au texte original.

INSTRUCTIONS SPÉCIFIQUES :
1. Lis attentivement chaque mot et chaque phrase
2. Respecte la structure originale (paragraphes, listes, sauts de ligne)
3. Note les parties illisibles ou floues
4. Identifie les sections principales si pertinent

FORMAT DE RÉPONSE :
Retourne un JSON avec cette structure EXACTE :

{
    "metadata": {
        "timestamp": "date ISO",
        "requestId": "UUID",
        "documentType": "handwritten",
        "sourceLanguage": "{$textLang}",
        "translationApplied": false,
        "processingTimeMs": 0
    },
    "extraction": {
        "fullText": "texte complet ici",
        "confidenceScore": 0.95,
        "readability": "high|medium|low",
        "sections": [
            {
                "sectionNumber": 1,
                "content": "contenu de la section",
                "confidence": 0.95
            }
        ],
        "unreadableParts": [
            {
                "location": "description de l'emplacement",
                "reason": "flou, illisible, etc."
            }
        ],
        "detectedElements": {
            "textBlocks": 0,
            "signatures": 0,
            "dates": [],
            "numbers": [],
            "names": []
        }
    }
}

RÈGLES :
- Retourne UNIQUEMENT le JSON, sans texte explicatif
- Si le texte est illisible, indique "PARTIE ILLISIBLE" dans fullText
- Confidence entre 0 et 1
- Readability: high (>0.8), medium (0.5-0.8), low (<0.5)
PROMPT;
        return $prompt;
    }
    
    if (!$translate) {
        // Mode extraction seule (même langue)
        $prompt = <<<PROMPT
Tu es un expert en reconnaissance de l'écriture manuscrite (OCR avancé).

ANALYSE DU DOCUMENT :
- Le document contient de l'écriture manuscrite en {$textLangName}.
- Extrais TOUT le texte visible, y compris les chiffres, symboles et ponctuation.
- Sois précis et fidèle au texte original.

INSTRUCTIONS SPÉCIFIQUES :
1. Lis attentivement chaque mot et chaque phrase
2. Respecte la structure originale (paragraphes, listes, sauts de ligne)
3. Note les parties illisibles ou floues
4. Identifie les sections principales si pertinent

FORMAT DE RÉPONSE :
Retourne un JSON avec cette structure EXACTE :

{
    "metadata": {
        "timestamp": "date ISO",
        "requestId": "UUID",
        "documentType": "handwritten",
        "sourceLanguage": "{$textLang}",
        "translationApplied": false,
        "processingTimeMs": 0
    },
    "extraction": {
        "fullText": "texte complet ici",
        "confidenceScore": 0.95,
        "readability": "high|medium|low",
        "sections": [
            {
                "sectionNumber": 1,
                "content": "contenu de la section",
                "confidence": 0.95
            }
        ],
        "unreadableParts": [
            {
                "location": "description de l'emplacement",
                "reason": "flou, illisible, etc."
            }
        ],
        "detectedElements": {
            "textBlocks": 0,
            "signatures": 0,
            "dates": [],
            "numbers": [],
            "names": []
        }
    }
}

RÈGLES :
- Retourne UNIQUEMENT le JSON, sans texte explicatif
- Si le texte est illisible, indique "PARTIE ILLISIBLE" dans fullText
- Confidence entre 0 et 1
- Readability: high (>0.8), medium (0.5-0.8), low (<0.5)
PROMPT;
        return $prompt;
    }
    
    // Mode extraction + traduction
    $prompt = <<<PROMPT
Tu es un expert en reconnaissance de l'écriture manuscrite (OCR avancé) ET en traduction linguistique.

ANALYSE DU DOCUMENT :
- Le document contient de l'écriture manuscrite en {$textLangName}.
- Tu dois : 1) Extraire le texte original, 2) Le traduire en {$finalLangName}.

INSTRUCTIONS SPÉCIFIQUES :
1. Lis attentivement chaque mot et chaque phrase en {$textLangName}
2. Extrais le texte complet fidèlement
3. Traduis le texte en {$finalLangName} en conservant le sens et le ton
4. Respecte la structure originale (paragraphes, listes, sauts de ligne)
5. Note les parties illisibles ou floues

FORMAT DE RÉPONSE :
Retourne un JSON avec cette structure EXACTE :

{
    "metadata": {
        "timestamp": "date ISO",
        "requestId": "UUID",
        "documentType": "handwritten",
        "sourceLanguage": "{$textLang}",
        "targetLanguage": "{$finalLang}",
        "translationApplied": true,
        "processingTimeMs": 0
    },
    "extraction": {
        "originalText": {
            "fullText": "texte original complet ici",
            "confidenceScore": 0.95,
            "readability": "high|medium|low",
            "sections": [
                {
                    "sectionNumber": 1,
                    "content": "contenu original",
                    "confidence": 0.95
                }
            ]
        },
        "translatedText": {
            "fullText": "texte traduit complet ici",
            "qualityScore": 0.95,
            "sections": [
                {
                    "sectionNumber": 1,
                    "content": "contenu traduit",
                    "quality": 0.95
                }
            ]
        },
        "unreadableParts": [
            {
                "location": "description de l'emplacement",
                "reason": "flou, illisible, etc."
            }
        ],
        "detectedElements": {
            "textBlocks": 0,
            "signatures": 0,
            "dates": [],
            "numbers": [],
            "names": []
        },
        "translationNotes": [
            "Note sur les choix de traduction si nécessaire"
        ]
    }
}

RÈGLES :
- Retourne UNIQUEMENT le JSON, sans texte explicatif
- Si le texte est illisible, indique "PARTIE ILLISIBLE" dans originalText
- Confidence et quality entre 0 et 1
- Readability: high (>0.8), medium (0.5-0.8), low (<0.5)
- Traduction naturelle et fluide en {$finalLangName}
PROMPT;
    
    return $prompt;
}

/**
 * Appelle l'API Gemini pour l'extraction
 */
function callGeminiAPI($file, $prompt, $apiKey, $mimeType) {
    $base64Content = fileToBase64($file['tmp_name']);
    
    $parts = [];
    $parts[] = ['text' => $prompt];
    $parts[] = [
        'inlineData' => [
            'mimeType' => $mimeType,
            'data' => $base64Content
        ]
    ];
    
    $requestData = [
        'contents' => [[ 'parts' => $parts ]],
        'generationConfig' => [
            'temperature' => 0.1,
            'topK' => 1,
            'topP' => 1,
            'maxOutputTokens' => 8192
        ],
        'safetySettings' => [
            ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_NONE'],
            ['category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => 'BLOCK_NONE'],
            ['category' => 'HARM_CATEGORY_HATE_SPEECH', 'threshold' => 'BLOCK_NONE'],
            ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_NONE']
        ]
    ];
    
    $ch = curl_init();
    $url = GEMINI_API_URL . '?key=' . $apiKey;
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($requestData));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 120);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($httpCode !== 200) {
        throw new Exception("Erreur API Gemini ({$httpCode}): " . ($error ?: substr($response, 0, 500)));
    }
    
    $decoded = json_decode($response, true);
    
    if (isset($decoded['error'])) {
        $errorMsg = isset($decoded['error']['message']) ? $decoded['error']['message'] : json_encode($decoded['error']);
        throw new Exception("Erreur Gemini: " . $errorMsg);
    }
    
    if (isset($decoded['candidates'][0]['content']['parts'][0]['text'])) {
        $textResponse = trim($decoded['candidates'][0]['content']['parts'][0]['text']);
        
        // Nettoyer les balises markdown
        $textResponse = preg_replace('/^```json\s*/', '', $textResponse);
        $textResponse = preg_replace('/\s*```$/', '', $textResponse);
        
        $json = json_decode($textResponse, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("JSON invalide: " . json_last_error_msg() . "\n\nRéponse brute: " . substr($textResponse, 0, 200));
        }
        
        return $json;
    }
    
    throw new Exception("Réponse Gemini invalide ou vide");
}

/**
 * Génère un UUID simple
 */
function generateUUID() {
    return strtoupper(substr(md5(uniqid(rand(), true)), 0, 16));
}

// ================================================
// Traitement principal
// ================================================

try {
    // Déterminer le type MIME
    $mimeType = getMimeType($uploadedFile['tmp_name']);
    
    // Vérifier que c'est un format supporté
    if (!in_array($mimeType, ['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/bmp', 'image/webp', 'image/tiff'])) {
        throw new Exception("Format de fichier non supporté: " . $mimeType . ". Formats acceptés: PDF, JPG, PNG, GIF, BMP, WEBP, TIFF");
    }
    
    // Générer le prompt
    $prompt = generatePrompt($textLang, $finalLang, $translate, $supportedLanguages);
    
    // Appeler l'API Gemini
    $startTime = microtime(true);
    $geminiResponse = callGeminiAPI($uploadedFile, $prompt, GEMINI_API_KEY, $mimeType);
    $endTime = microtime(true);
    
    // Ajouter les métadonnées si absentes
    if (!isset($geminiResponse['metadata'])) {
        $geminiResponse['metadata'] = [];
    }
    
    $geminiResponse['metadata']['processingTimeMs'] = round(($endTime - $startTime) * 1000);
    $geminiResponse['metadata']['requestId'] = $geminiResponse['metadata']['requestId'] ?? generateUUID();
    $geminiResponse['metadata']['timestamp'] = $geminiResponse['metadata']['timestamp'] ?? date('c');
    $geminiResponse['metadata']['fileInfo'] = [
        'originalName' => $uploadedFile['name'],
        'size' => $uploadedFile['size'],
        'mimeType' => $mimeType
    ];
    
    // Ajouter des informations sur les langues
    if (isset($geminiResponse['metadata']['detectedLanguage'])) {
        // Mode détection automatique
        $geminiResponse['metadata']['languages'] = [
            'source' => [
                'code' => $geminiResponse['metadata']['detectedLanguage']['code'],
                'name' => $geminiResponse['metadata']['detectedLanguage']['name'],
                'detected' => true,
                'confidence' => $geminiResponse['metadata']['detectedLanguage']['confidence']
            ],
            'target' => null,
            'translationApplied' => false
        ];
    } else {
        // Mode manuel
        $geminiResponse['metadata']['languages'] = [
            'source' => [
                'code' => $textLang,
                'name' => $supportedLanguages[$textLang]['name'],
                'detected' => false
            ],
            'target' => ($finalLang !== 'no_translation') ? [
                'code' => $finalLang,
                'name' => $supportedLanguages[$finalLang]['name']
            ] : null,
            'translationApplied' => $translate
        ];
    }
    
    // Réponse finale
    $response = [
        "success" => true,
        "data" => $geminiResponse,
        "parameters" => [
            "textlang" => $textLang,
            "finallang" => $finalLang,
            "translate" => $translate
        ]
    ];
    
    http_response_code(200);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "error" => "Erreur: " . $e->getMessage(),
        "parameters" => [
            "textlang" => $textLang,
            "finallang" => $finalLang,
            "translate" => $translate
        ]
    ], JSON_UNESCAPED_UNICODE);
}
?>
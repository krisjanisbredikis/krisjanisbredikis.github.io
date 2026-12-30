<?php
/**
 * api.php — secure answer proxy for Answer Finder
 * ------------------------------------------------
 * Keeps your API key on the SERVER so it is never exposed in the browser,
 * and removes any CORS problems. Works with any OpenAI-compatible provider
 * (OpenAI, Groq, OpenRouter, Together, local gateways, etc.).
 *
 * SETUP
 *   1. Put this file next to index.html on any PHP host.
 *   2. Set your key + provider below (env vars are recommended over hard-coding).
 *   3. In the app, choose "Your AI key", set the API base URL to this file's URL
 *      (e.g. https://yoursite.com/api.php) and leave the key field blank.
 *
 * It accepts POST JSON either as:
 *   { "question": "...", "image": "<optional data URL>", "model": "optional" }
 * or a raw OpenAI chat body ({ "messages": [...] }), and returns { "answer": "..." }.
 */

declare(strict_types=1);

// ---------- CONFIG ----------
$PROVIDER_BASE = getenv('AI_BASE')  ?: 'https://api.openai.com/v1';   // e.g. https://api.groq.com/openai/v1
$API_KEY       = getenv('AI_KEY')   ?: 'PUT-YOUR-KEY-HERE';           // export AI_KEY=... on the server
$MODEL         = getenv('AI_MODEL') ?: 'gpt-4o-mini';                 // e.g. llama-3.3-70b-versatile
$ALLOW_ORIGIN  = getenv('AI_ALLOW_ORIGIN') ?: '*';                    // tighten to your domain in production

$SYSTEM_PROMPT =
  "You are a meticulous question-answering assistant. The user pasted a screenshot of a question; its text may have ".
  "been extracted by OCR and can contain small errors. First work out exactly what is being asked. Then give the ".
  "single most correct, defensible answer. If it is multiple choice, state the correct option first and clearly, then ".
  "one or two sentences of justification. For math or logic, give the final answer first, then the key steps. Keep it ".
  "concise and confident. If genuinely uncertain, say what the most likely answer is and why.";

// ---------- CORS ----------
header('Access-Control-Allow-Origin: ' . $ALLOW_ORIGIN);
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
  http_response_code(405); echo json_encode(['error' => 'POST only']); exit;
}
if ($API_KEY === 'PUT-YOUR-KEY-HERE' || $API_KEY === '') {
  http_response_code(500); echo json_encode(['error' => 'Server missing API key. Set the AI_KEY environment variable.']); exit;
}

// ---------- read request ----------
$raw = file_get_contents('php://input');
$in  = json_decode($raw, true);
if (!is_array($in)) { http_response_code(400); echo json_encode(['error' => 'Invalid JSON body']); exit; }

$model = isset($in['model']) && $in['model'] !== '' ? $in['model'] : $MODEL;

// Build messages: accept a raw OpenAI body, or the simple {question,image} shape.
if (isset($in['messages']) && is_array($in['messages'])) {
  $messages = $in['messages'];
} else {
  $question = trim((string)($in['question'] ?? ''));
  $userText = $question !== ''
    ? "Here is the question (OCR text):\n\n{$question}\n\nGive the most correct answer."
    : "A screenshot of a question is attached. Read it and give the most correct answer.";

  if (!empty($in['image'])) {
    // vision: send text + image together
    $content = [
      ['type' => 'text', 'text' => $userText],
      ['type' => 'image_url', 'image_url' => ['url' => $in['image']]],
    ];
  } else {
    $content = $userText;
  }
  $messages = [
    ['role' => 'system', 'content' => $SYSTEM_PROMPT],
    ['role' => 'user',   'content' => $content],
  ];
}

$payload = json_encode([
  'model'       => $model,
  'temperature' => 0.2,
  'messages'    => $messages,
]);

// ---------- call provider ----------
$ch = curl_init(rtrim($PROVIDER_BASE, '/') . '/chat/completions');
curl_setopt_array($ch, [
  CURLOPT_POST           => true,
  CURLOPT_POSTFIELDS     => $payload,
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_TIMEOUT        => 60,
  CURLOPT_HTTPHEADER     => [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $API_KEY,
    // OpenRouter likes these; harmless elsewhere:
    'HTTP-Referer: ' . ($_SERVER['HTTP_HOST'] ?? 'localhost'),
    'X-Title: Answer Finder',
  ],
]);

$resp = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$cerr = curl_error($ch);
curl_close($ch);

if ($resp === false) {
  http_response_code(502); echo json_encode(['error' => 'Upstream request failed: ' . $cerr]); exit;
}
if ($code < 200 || $code >= 300) {
  http_response_code($code); echo json_encode(['error' => 'Provider error', 'detail' => substr($resp, 0, 600)]); exit;
}

$data   = json_decode($resp, true);
$answer = $data['choices'][0]['message']['content'] ?? null;
if ($answer === null) { http_response_code(502); echo json_encode(['error' => 'No answer in provider response']); exit; }

echo json_encode(['answer' => $answer]);

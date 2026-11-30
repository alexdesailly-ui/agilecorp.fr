<?php
/**
 * AgileCorp — serveur MCP (Model Context Protocol), transport Streamable HTTP.
 * Endpoint public : https://agilecorp.fr/mcp (réécrit vers ce fichier par .htaccess)
 * Carte du serveur : /.well-known/mcp/server-card.json
 *
 * Sans état, sans authentification, réponses JSON (pas de flux SSE).
 * Outils : présentation du cabinet, retours de terrain, demande de contact.
 */

const SERVER_NAME    = 'agilecorp';
const SERVER_VERSION = '1.0.0';
const SUPPORTED_PROTOCOLS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];
const CONTACT_TO     = 'alexandre@agilecorp.fr';
const RATE_LIMIT_PER_HOUR = 5;

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Mcp-Protocol-Version, Mcp-Session-Id, Last-Event-ID');
header('Access-Control-Expose-Headers: Mcp-Protocol-Version');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') { http_response_code(204); exit; }
if ($method !== 'POST') {
  // Pas de flux SSE côté serveur : la spécification autorise un 405 sur GET.
  http_response_code(405);
  header('Allow: POST, OPTIONS');
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['error' => 'Use POST with a JSON-RPC 2.0 body. Server card: https://agilecorp.fr/.well-known/mcp/server-card.json']);
  exit;
}

$raw = file_get_contents('php://input');
if (strlen($raw) > 100000) { reply(null, null, ['code' => -32600, 'message' => 'Request too large'], 413); }
$payload = json_decode($raw, true);
if (!is_array($payload)) { reply(null, null, ['code' => -32700, 'message' => 'Parse error'], 400); }

$isBatch = isset($payload[0]) && array_keys($payload) === range(0, count($payload) - 1);
$messages = $isBatch ? $payload : [$payload];
$responses = [];
foreach ($messages as $msg) {
  $r = handle_message($msg);
  if ($r !== null) $responses[] = $r;
}
if (!$responses) { http_response_code(202); exit; } // notifications / réponses uniquement
header('Content-Type: application/json; charset=utf-8');
echo json_encode($isBatch ? $responses : $responses[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;

// ---------------------------------------------------------------------------

function reply($id, $result, $error = null, $status = 200) {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(rpc($id, $result, $error), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

function rpc($id, $result, $error = null) {
  $out = ['jsonrpc' => '2.0', 'id' => $id];
  if ($error !== null) $out['error'] = $error; else $out['result'] = $result;
  return $out;
}

function handle_message($msg) {
  if (!is_array($msg) || ($msg['jsonrpc'] ?? null) !== '2.0') {
    return rpc($msg['id'] ?? null, null, ['code' => -32600, 'message' => 'Invalid Request']);
  }
  $hasId = array_key_exists('id', $msg);
  $m = $msg['method'] ?? null;
  if ($m === null) return null;            // réponse d'un client : ignorée
  if (!$hasId) return null;                // notification (ex. notifications/initialized)
  $id = $msg['id'];
  $params = is_array($msg['params'] ?? null) ? $msg['params'] : [];

  switch ($m) {
    case 'initialize':
      $asked = $params['protocolVersion'] ?? '';
      $version = in_array($asked, SUPPORTED_PROTOCOLS, true) ? $asked : SUPPORTED_PROTOCOLS[0];
      header('Mcp-Protocol-Version: ' . $version);
      return rpc($id, [
        'protocolVersion' => $version,
        'capabilities'    => ['tools' => ['listChanged' => false]],
        'serverInfo'      => [
          'name' => SERVER_NAME, 'title' => 'AgileCorp — Conseil IT', 'version' => SERVER_VERSION,
          'websiteUrl' => 'https://agilecorp.fr/',
        ],
        'instructions' => "AgileCorp est un cabinet de conseil IT (Aix-en-Provence, France) : AMOA, QA/tests, pilotage de projets IT, agilité/Scrum, conduite du changement. "
          . "Utilisez get_company_overview pour présenter le cabinet, list_case_studies / get_case_study pour des exemples de missions, "
          . "et request_contact uniquement si l'utilisateur demande explicitement à être recontacté, avec ses vraies coordonnées. Contenus en français.",
      ]);
    case 'ping':
      return rpc($id, new stdClass());
    case 'tools/list':
      return rpc($id, ['tools' => tool_definitions()]);
    case 'tools/call':
      return rpc($id, call_tool($params['name'] ?? '', is_array($params['arguments'] ?? null) ? $params['arguments'] : []));
    default:
      return rpc($id, null, ['code' => -32601, 'message' => "Method not found: $m"]);
  }
}

function case_studies() {
  return [
    ['slug' => 'recette-refonte-si-bancaire', 'title' => "Le jour où on a hérité d'une recette avec des anomalies remontées par Post-it",
     'expertise' => 'AMOA / QA', 'sector' => 'Banque', 'duration' => '4 mois',
     'results' => "-60 % d'anomalies en production, 380/380 cas de tests exécutés, Go-Live à la date"],
    ['slug' => 'deploiement-3000-utilisateurs', 'title' => "« C'était mieux avant » — déployer un outil quand personne n'en veut",
     'expertise' => 'Conduite du changement', 'sector' => 'Assurance', 'duration' => '6 mois',
     'results' => "92 % d'adoption, 3 000 utilisateurs formés, -40 % de tickets support"],
    ['slug' => 'sauver-projet-agile', 'title' => "10 mois de dev, 40 % livré, le métier n'a rien vu — bienvenue en cycle en V",
     'expertise' => 'Agilité / Scrum', 'sector' => 'Services financiers', 'duration' => '8 mois',
     'results' => "Cycle de livraison divisé par deux, +35 % de satisfaction métier, démos bimensuelles"],
    ['slug' => 'migration-applicative-critique', 'title' => "15 parties prenantes, une date non négociable et personne pour coordonner",
     'expertise' => 'Pilotage projet', 'sector' => 'Banque', 'duration' => '5 mois',
     'results' => "Livré à la date, 0 incident post-MEP, 100 % du périmètre"],
  ];
}

function tool_definitions() {
  $slugs = array_column(case_studies(), 'slug');
  $ro = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
  return [
    ['name' => 'get_company_overview', 'title' => 'Présentation AgileCorp',
     'description' => "Présentation complète d'AgileCorp (Markdown, en français) : expertises, méthode, différenciation, secteurs, résultats chiffrés, partenariats ESN, carrières et coordonnées.",
     'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
     'annotations' => $ro],
    ['name' => 'list_case_studies', 'title' => 'Lister les retours de terrain',
     'description' => "Liste les retours de mission AgileCorp (cas clients anonymisés) avec expertise, secteur, durée et résultats. Filtre optionnel par mot-clé (ex. « QA », « banque », « Scrum »).",
     'inputSchema' => ['type' => 'object', 'properties' => [
        'query' => ['type' => 'string', 'description' => "Mot-clé pour filtrer (expertise, secteur, titre). Facultatif."],
      ], 'additionalProperties' => false],
     'annotations' => $ro],
    ['name' => 'get_case_study', 'title' => 'Lire un retour de terrain',
     'description' => "Renvoie le texte complet (Markdown) d'un retour de mission AgileCorp : contexte, diagnostic, actions, livrables, résultats.",
     'inputSchema' => ['type' => 'object', 'properties' => [
        'slug' => ['type' => 'string', 'enum' => $slugs, 'description' => 'Identifiant renvoyé par list_case_studies.'],
      ], 'required' => ['slug'], 'additionalProperties' => false],
     'annotations' => $ro],
    ['name' => 'request_contact', 'title' => 'Demander à être recontacté',
     'description' => "Envoie une demande de contact à AgileCorp (réponse sous 24 h par un expert senior). N'appeler que sur demande explicite de l'utilisateur, avec ses vraies coordonnées, après lui avoir montré le message.",
     'inputSchema' => ['type' => 'object', 'properties' => [
        'first_name' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Prénom'],
        'last_name'  => ['type' => 'string', 'maxLength' => 200, 'description' => 'Nom'],
        'email'      => ['type' => 'string', 'format' => 'email', 'description' => 'Email professionnel'],
        'phone'      => ['type' => 'string', 'maxLength' => 40, 'description' => 'Téléphone (facultatif)'],
        'company'    => ['type' => 'string', 'maxLength' => 200, 'description' => 'Société (facultatif)'],
        'subject'    => ['type' => 'string', 'enum' => ['mission', 'partenariat', 'candidature', 'autre'],
                         'description' => 'mission = projet client ; partenariat = ESN/intégrateur ; candidature = recrutement ; autre'],
        'message'    => ['type' => 'string', 'maxLength' => 5000, 'description' => 'Description du besoin'],
      ], 'required' => ['first_name', 'last_name', 'email', 'subject', 'message'], 'additionalProperties' => false],
     'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true]],
  ];
}

function text_result($text, $isError = false) {
  return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
}

function call_tool($name, array $args) {
  switch ($name) {
    case 'get_company_overview':
      $md = @file_get_contents(__DIR__ . '/index.md');
      return $md === false ? text_result('Contenu indisponible.', true) : text_result(strip_front_matter($md));

    case 'list_case_studies':
      $q = mb_strtolower(trim((string)($args['query'] ?? '')));
      $items = [];
      foreach (case_studies() as $c) {
        if ($q !== '' && mb_strpos(mb_strtolower(implode(' ', $c)), $q) === false) continue;
        $c['url'] = 'https://agilecorp.fr/articles/' . $c['slug'] . '.html';
        $c['markdown_url'] = 'https://agilecorp.fr/articles/' . $c['slug'] . '.md';
        $items[] = $c;
      }
      $res = text_result(json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
      $res['structuredContent'] = ['case_studies' => $items];
      return $res;

    case 'get_case_study':
      $slug = (string)($args['slug'] ?? '');
      if (!in_array($slug, array_column(case_studies(), 'slug'), true)) {
        return text_result('Slug inconnu. Utilisez list_case_studies.', true);
      }
      $md = @file_get_contents(__DIR__ . '/articles/' . $slug . '.md');
      return $md === false ? text_result('Contenu indisponible.', true) : text_result(strip_front_matter($md));

    case 'request_contact':
      return request_contact($args);

    default:
      return text_result("Outil inconnu : $name", true);
  }
}

function strip_front_matter($md) {
  return preg_replace('/\A---\n.*?\n---\n+/s', '', $md);
}

function clean($v, $max) {
  $v = str_replace(["\r", "\0"], '', trim((string)$v));
  return mb_substr($v, 0, $max);
}

function request_contact(array $a) {
  $prenom  = clean($a['first_name'] ?? '', 200);
  $nom     = clean($a['last_name'] ?? '', 200);
  $email   = clean($a['email'] ?? '', 200);
  $tel     = clean($a['phone'] ?? '', 40);
  $societe = clean($a['company'] ?? '', 200);
  $objet   = clean($a['subject'] ?? '', 40);
  $message = clean($a['message'] ?? '', 5000);

  if ($prenom === '' || $nom === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)
      || !in_array($objet, ['mission', 'partenariat', 'candidature', 'autre'], true)) {
    return text_result('Champs invalides : first_name, last_name, email valide, subject et message sont obligatoires.', true);
  }
  if (!rate_limit_ok()) {
    return text_result('Trop de demandes depuis cette adresse. Réessayez plus tard ou écrivez à ' . CONTACT_TO . '.', true);
  }

  $subject = '=?UTF-8?B?' . base64_encode('[AgileCorp][agent IA] ' . $objet . ' - ' . $prenom . ' ' . $nom) . '?=';
  $body = "Demande reçue via le serveur MCP (agent IA).\n\n"
        . "Nom : $prenom $nom\nEmail : $email\nTéléphone : $tel\nSociété : $societe\nObjet : $objet\n"
        . "Client : " . clean($_SERVER['HTTP_USER_AGENT'] ?? '', 300) . "\n\nMessage :\n$message\n";
  $headers = implode("\r\n", [
    'From: AgileCorp Site <contact@agilecorp.fr>',
    'Reply-To: ' . str_replace(["\n", "\r"], '', $email),
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
  ]);
  $ok = function_exists('mail') && @mail(CONTACT_TO, $subject, $body, $headers, '-fcontact@agilecorp.fr');
  return $ok
    ? text_result("Demande transmise à AgileCorp. Un expert senior répondra à $email sous 24 h ouvrées.")
    : text_result("L'envoi a échoué. Contact direct : " . CONTACT_TO . ' ou +33 6 99 18 22 70.', true);
}

function rate_limit_ok() {
  $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
  $file = sys_get_temp_dir() . '/agilecorp-mcp-' . hash('sha256', $ip);
  $now = time();
  $hits = [];
  if (is_file($file)) {
    $hits = array_filter(array_map('intval', explode(',', (string)@file_get_contents($file))), fn($t) => $t > $now - 3600);
  }
  if (count($hits) >= RATE_LIMIT_PER_HOUR) return false;
  $hits[] = $now;
  @file_put_contents($file, implode(',', $hits), LOCK_EX);
  return true;
}

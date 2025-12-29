<?php
/**
 * ============================================================================
 * PLATINUM FUNDING GROUP - NOTEBOOKLM + LENDER REQUIREMENTS API
 * ============================================================================
 * 
 * Complete API for:
 * - Lender requirements lookup (with web scrape fallback)
 * - NotebookLM knowledge base queries
 * - Audio briefing generation
 * - Training content retrieval
 * - Sync status monitoring
 * 
 * Endpoints:
 * GET  ?action=requirements&lender=Chase Bank
 * GET  ?action=search&q=0% APR business cards
 * GET  ?action=training&category=credit_basics
 * GET  ?action=knowledge&notebook_id=xxx
 * GET  ?action=stats
 * GET  ?action=sync_status
 * POST ?action=generate_briefing
 * POST ?action=scrape_requirements
 * POST ?action=log_usage
 * 
 * ============================================================================
 */

// CORS Headers
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key, Authorization');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// ============================================================================
// CONFIGURATION
// ============================================================================

$config = [
    // Database
    'db' => [
        'host' => 'localhost',
        'name' => 'u442031809_dzXPV',
        'user' => 'u442031809_YDIYx',
        'pass' => 'Chewy011!1956'
    ],
    
    // n8n Webhooks
    'webhooks' => [
        'jenni_chat' => 'https://jcr656.app.n8n.cloud/webhook/jenni-chat',
        'jenni_enhanced' => 'https://jcr656.app.n8n.cloud/webhook/jenni-chat-enhanced',
        'audio_briefing' => 'https://jcr656.app.n8n.cloud/webhook/generate-audio-briefing',
        'requirements_lookup' => 'https://jcr656.app.n8n.cloud/webhook/lender-requirements',
        'notebooklm_sync' => 'https://jcr656.app.n8n.cloud/webhook/notebooklm-sync'
    ],
    
    // API Keys
    'gemini_api_key' => 'AIzaSyBQJKQIiexeLvuKOBWqlCvdWqG2lJVRO8o',
    'apify_token' => 'apify_api_KoBfWaFOxPSNS4t4PAtWQ1erBQRp663ns2f9',
    
    // Cache Settings
    'cache_ttl_hours' => 168, // 7 days
    'scrape_cooldown_hours' => 24
];

// ============================================================================
// DATABASE CONNECTION
// ============================================================================

try {
    $pdo = new PDO(
        "mysql:host={$config['db']['host']};dbname={$config['db']['name']};charset=utf8mb4",
        $config['db']['user'],
        $config['db']['pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    respond(['success' => false, 'error' => 'Database connection failed'], 500);
}

// ============================================================================
// ROUTING
// ============================================================================

$action = $_GET['action'] ?? $_POST['action'] ?? 'requirements';
$startTime = microtime(true);

try {
    switch ($action) {
        case 'requirements':
            handleRequirements($pdo, $config);
            break;
        case 'search':
            handleSearch($pdo);
            break;
        case 'training':
            handleTraining($pdo);
            break;
        case 'knowledge':
            handleKnowledge($pdo);
            break;
        case 'briefing':
        case 'get_briefing':
            handleGetBriefing($pdo);
            break;
        case 'generate_briefing':
            handleGenerateBriefing($pdo, $config);
            break;
        case 'scrape_requirements':
            handleScrapeRequirements($pdo, $config);
            break;
        case 'stats':
            handleStats($pdo);
            break;
        case 'sync_status':
            handleSyncStatus($pdo);
            break;
        case 'trigger_sync':
            handleTriggerSync($config);
            break;
        case 'log_usage':
            handleLogUsage($pdo);
            break;
        default:
            respond(['success' => false, 'error' => 'Unknown action: ' . $action], 400);
    }
} catch (Exception $e) {
    respond(['success' => false, 'error' => $e->getMessage()], 500);
}

// ============================================================================
// HANDLER: LENDER REQUIREMENTS
// ============================================================================

function handleRequirements($pdo, $config) {
    $lenderName = trim($_GET['lender'] ?? $_GET['lender_name'] ?? $_POST['lender'] ?? '');
    $forceRefresh = filter_var($_GET['force_refresh'] ?? false, FILTER_VALIDATE_BOOLEAN);
    
    if (empty($lenderName)) {
        respond(['success' => false, 'error' => 'Lender name required. Use ?lender=Bank Name'], 400);
    }
    
    // Log the request
    logApiUsage($pdo, 'requirements', $lenderName);
    
    // Step 1: Check database first
    $stmt = $pdo->prepare("
        SELECT r.*, 
               k.summary as notebook_summary,
               k.insights_json as notebook_insights
        FROM wp_lender_requirements r
        LEFT JOIN wp_lender_knowledge_base k ON 
            LOWER(k.notebook_title) LIKE CONCAT('%', LOWER(:lender1), '%')
        WHERE LOWER(r.lender_name) LIKE CONCAT('%', LOWER(:lender2), '%')
        ORDER BY r.last_updated DESC
        LIMIT 1
    ");
    $stmt->execute([':lender1' => $lenderName, ':lender2' => $lenderName]);
    $cached = $stmt->fetch();
    
    // Check if cache is fresh enough
    $cacheValid = false;
    if ($cached && !$forceRefresh) {
        $lastUpdated = strtotime($cached['last_updated']);
        $cacheAge = (time() - $lastUpdated) / 3600; // hours
        $cacheValid = $cacheAge < $config['cache_ttl_hours'];
    }
    
    if ($cacheValid) {
        // Return cached data
        respond([
            'success' => true,
            'source' => 'database',
            'cached' => true,
            'lenderName' => $cached['lender_name'],
            'requirements' => formatRequirements($cached),
            'notebookContext' => $cached['notebook_summary'] ? [
                'summary' => $cached['notebook_summary'],
                'insights' => json_decode($cached['notebook_insights'] ?? '[]', true)
            ] : null,
            'lastUpdated' => $cached['last_updated'],
            'cacheAgeHours' => round((time() - strtotime($cached['last_updated'])) / 3600, 1)
        ]);
    }
    
    // Step 2: Try n8n webhook for fresh data
    $webhookResult = callN8nWebhook($config['webhooks']['requirements_lookup'], [
        'lenderName' => $lenderName,
        'forceRefresh' => true
    ]);
    
    if ($webhookResult && $webhookResult['success']) {
        respond($webhookResult);
    }
    
    // Step 3: Fallback - return partial data or generic response
    if ($cached) {
        respond([
            'success' => true,
            'source' => 'database',
            'cached' => true,
            'stale' => true,
            'lenderName' => $cached['lender_name'],
            'requirements' => formatRequirements($cached),
            'lastUpdated' => $cached['last_updated'],
            'note' => 'Data may be outdated. Refresh scheduled.'
        ]);
    }
    
    // No data found
    respond([
        'success' => true,
        'source' => 'none',
        'lenderName' => $lenderName,
        'requirements' => getGenericRequirements(),
        'note' => "Specific requirements for {$lenderName} not yet in database. Showing typical requirements.",
        'actions' => [
            'Visit ' . $lenderName . ' official website',
            'Contact their business lending department',
            'Speak with a Platinum Funding Group advisor'
        ]
    ]);
}

// ============================================================================
// HANDLER: SEARCH
// ============================================================================

function handleSearch($pdo) {
    $query = trim($_GET['q'] ?? $_GET['query'] ?? '');
    $limit = min((int)($_GET['limit'] ?? 10), 50);
    $searchType = $_GET['type'] ?? 'all'; // all, requirements, knowledge, training
    
    if (empty($query)) {
        respond(['success' => false, 'error' => 'Search query required. Use ?q=your search'], 400);
    }
    
    $results = [
        'query' => $query,
        'results' => []
    ];
    
    // Search requirements
    if ($searchType === 'all' || $searchType === 'requirements') {
        $stmt = $pdo->prepare("
            SELECT lender_name, credit_score_min, loan_types, special_notes, website_url,
                   MATCH(lender_name, loan_types, special_notes) AGAINST(:q IN NATURAL LANGUAGE MODE) as relevance
            FROM wp_lender_requirements
            WHERE MATCH(lender_name, loan_types, special_notes) AGAINST(:q IN NATURAL LANGUAGE MODE)
            ORDER BY relevance DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':q', $query);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $results['requirements'] = $stmt->fetchAll();
    }
    
    // Search knowledge base
    if ($searchType === 'all' || $searchType === 'knowledge') {
        $stmt = $pdo->prepare("
            SELECT notebook_id, notebook_title, LEFT(summary, 300) as summary_preview,
                   MATCH(summary) AGAINST(:q IN NATURAL LANGUAGE MODE) as relevance
            FROM wp_lender_knowledge_base
            WHERE MATCH(summary) AGAINST(:q IN NATURAL LANGUAGE MODE)
            ORDER BY relevance DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':q', $query);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $results['knowledge'] = $stmt->fetchAll();
    }
    
    // Search training content
    if ($searchType === 'all' || $searchType === 'training') {
        $stmt = $pdo->prepare("
            SELECT id, category, title, LEFT(answer, 300) as answer_preview,
                   MATCH(title, question, answer) AGAINST(:q IN NATURAL LANGUAGE MODE) as relevance
            FROM wp_lender_training_content
            WHERE is_active = TRUE 
            AND MATCH(title, question, answer) AGAINST(:q IN NATURAL LANGUAGE MODE)
            ORDER BY relevance DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':q', $query);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $results['training'] = $stmt->fetchAll();
    }
    
    $results['success'] = true;
    $results['totalResults'] = 
        count($results['requirements'] ?? []) + 
        count($results['knowledge'] ?? []) + 
        count($results['training'] ?? []);
    
    respond($results);
}

// ============================================================================
// HANDLER: TRAINING CONTENT
// ============================================================================

function handleTraining($pdo) {
    $category = $_GET['category'] ?? null;
    $difficulty = $_GET['difficulty'] ?? null;
    $featured = filter_var($_GET['featured'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $limit = min((int)($_GET['limit'] ?? 20), 100);
    
    // Build query
    $sql = "SELECT * FROM wp_lender_training_content WHERE is_active = TRUE";
    $params = [];
    
    if ($category) {
        $sql .= " AND category = :category";
        $params[':category'] = $category;
    }
    if ($difficulty) {
        $sql .= " AND difficulty_level = :difficulty";
        $params[':difficulty'] = $difficulty;
    }
    if ($featured) {
        $sql .= " AND is_featured = TRUE";
    }
    
    $sql .= " ORDER BY is_featured DESC, helpful_votes DESC, views DESC LIMIT :limit";
    
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $content = $stmt->fetchAll();
    
    // Get categories summary
    $catStmt = $pdo->query("SELECT * FROM vw_training_by_category");
    $categories = $catStmt->fetchAll();
    
    respond([
        'success' => true,
        'categories' => $categories,
        'content' => $content,
        'count' => count($content),
        'filters' => [
            'category' => $category,
            'difficulty' => $difficulty,
            'featured' => $featured
        ]
    ]);
}

// ============================================================================
// HANDLER: KNOWLEDGE BASE
// ============================================================================

function handleKnowledge($pdo) {
    $notebookId = $_GET['notebook_id'] ?? null;
    $limit = min((int)($_GET['limit'] ?? 10), 50);
    
    if ($notebookId) {
        // Get specific notebook
        $stmt = $pdo->prepare("SELECT * FROM wp_lender_knowledge_base WHERE notebook_id = :id");
        $stmt->execute([':id' => $notebookId]);
        $notebook = $stmt->fetch();
        
        if (!$notebook) {
            respond(['success' => false, 'error' => 'Notebook not found'], 404);
        }
        
        // Parse JSON fields
        $notebook['insights'] = json_decode($notebook['insights_json'] ?? '[]', true);
        $notebook['flash_cards'] = json_decode($notebook['flash_cards_json'] ?? '[]', true);
        $notebook['briefings'] = json_decode($notebook['briefings_json'] ?? '[]', true);
        $notebook['sources'] = json_decode($notebook['sources_json'] ?? '[]', true);
        $notebook['audio_urls'] = json_decode($notebook['audio_urls_json'] ?? '[]', true);
        
        // Remove raw JSON
        unset($notebook['insights_json'], $notebook['flash_cards_json'], 
              $notebook['briefings_json'], $notebook['sources_json'], 
              $notebook['audio_urls_json'], $notebook['video_urls_json']);
        
        respond(['success' => true, 'notebook' => $notebook]);
    }
    
    // List recent notebooks
    $stmt = $pdo->query("SELECT * FROM vw_recent_knowledge LIMIT $limit");
    $notebooks = $stmt->fetchAll();
    
    respond([
        'success' => true,
        'notebooks' => $notebooks,
        'count' => count($notebooks)
    ]);
}

// ============================================================================
// HANDLER: GET BRIEFING
// ============================================================================

function handleGetBriefing($pdo) {
    $id = $_GET['id'] ?? $_GET['briefing_id'] ?? null;
    $email = $_GET['email'] ?? null;
    
    if (!$id && !$email) {
        respond(['success' => false, 'error' => 'Briefing ID or email required'], 400);
    }
    
    if ($id) {
        $stmt = $pdo->prepare("SELECT * FROM wp_lender_audio_briefings WHERE id = :id");
        $stmt->execute([':id' => $id]);
    } else {
        $stmt = $pdo->prepare("
            SELECT * FROM wp_lender_audio_briefings 
            WHERE client_email = :email 
            ORDER BY generated_at DESC LIMIT 1
        ");
        $stmt->execute([':email' => $email]);
    }
    
    $briefing = $stmt->fetch();
    
    if (!$briefing) {
        respond(['success' => false, 'error' => 'Briefing not found'], 404);
    }
    
    // Parse JSON
    $briefing['lenders_included'] = json_decode($briefing['lenders_included_json'] ?? '[]', true);
    unset($briefing['lenders_included_json']);
    
    respond(['success' => true, 'briefing' => $briefing]);
}

// ============================================================================
// HANDLER: GENERATE BRIEFING
// ============================================================================

function handleGenerateBriefing($pdo, $config) {
    $input = getJsonInput();
    
    $required = ['clientName', 'creditScore', 'state'];
    foreach ($required as $field) {
        if (empty($input[$field])) {
            respond(['success' => false, 'error' => "Missing required field: $field"], 400);
        }
    }
    
    // Call n8n webhook
    $result = callN8nWebhook($config['webhooks']['audio_briefing'], [
        'clientName' => $input['clientName'],
        'creditScore' => (int)$input['creditScore'],
        'bureau' => $input['bureau'] ?? 'TU',
        'state' => strtoupper($input['state']),
        'lenderType' => $input['lenderType'] ?? 'BUSINESS',
        'fundingGoal' => $input['fundingGoal'] ?? 'general business funding',
        'email' => $input['email'] ?? null
    ]);
    
    if (!$result) {
        respond(['success' => false, 'error' => 'Failed to generate briefing'], 500);
    }
    
    // Save to database
    if ($result['success'] ?? false) {
        $stmt = $pdo->prepare("
            INSERT INTO wp_lender_audio_briefings 
            (client_name, client_email, credit_score, bureau, state_code, lender_type,
             funding_goal, audio_script, lenders_included_json, lender_count,
             script_word_count, estimated_duration, gemini_enhanced, generated_at)
            VALUES 
            (:name, :email, :score, :bureau, :state, :type, :goal, :script, :lenders,
             :count, :words, :duration, 1, NOW())
        ");
        
        $stmt->execute([
            ':name' => $input['clientName'],
            ':email' => $input['email'] ?? null,
            ':score' => (int)$input['creditScore'],
            ':bureau' => $input['bureau'] ?? 'TU',
            ':state' => strtoupper($input['state']),
            ':type' => $input['lenderType'] ?? 'BUSINESS',
            ':goal' => $input['fundingGoal'] ?? '',
            ':script' => $result['audioScript'] ?? '',
            ':lenders' => json_encode($result['topLenders'] ?? []),
            ':count' => $result['lenderCount'] ?? 0,
            ':words' => $result['scriptWordCount'] ?? 0,
            ':duration' => $result['estimatedDuration'] ?? ''
        ]);
        
        $result['briefingId'] = $pdo->lastInsertId();
    }
    
    respond($result);
}

// ============================================================================
// HANDLER: SCRAPE REQUIREMENTS (Manual trigger)
// ============================================================================

function handleScrapeRequirements($pdo, $config) {
    $input = getJsonInput();
    $lenderName = trim($input['lenderName'] ?? $input['lender'] ?? '');
    
    if (empty($lenderName)) {
        respond(['success' => false, 'error' => 'Lender name required'], 400);
    }
    
    // Call n8n to do the scraping
    $result = callN8nWebhook($config['webhooks']['requirements_lookup'], [
        'lenderName' => $lenderName,
        'forceRefresh' => true
    ]);
    
    respond($result ?? ['success' => false, 'error' => 'Scrape failed']);
}

// ============================================================================
// HANDLER: STATS
// ============================================================================

function handleStats($pdo) {
    $stats = [];
    
    // Requirements coverage
    $stmt = $pdo->query("SELECT * FROM vw_requirements_coverage");
    $stats['requirements_by_source'] = $stmt->fetchAll();
    
    // Total requirements
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM wp_lender_requirements");
    $stats['total_requirements'] = $stmt->fetch()['total'];
    
    // Knowledge base
    $stmt = $pdo->query("SELECT COUNT(*) as total, SUM(flash_card_count) as flash_cards FROM wp_lender_knowledge_base");
    $row = $stmt->fetch();
    $stats['notebooks'] = $row['total'];
    $stats['flash_cards'] = $row['flash_cards'];
    
    // Training content
    $stmt = $pdo->query("SELECT COUNT(*) as total, SUM(views) as views FROM wp_lender_training_content WHERE is_active=1");
    $row = $stmt->fetch();
    $stats['training_items'] = $row['total'];
    $stats['training_views'] = $row['views'];
    
    // Briefings
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM wp_lender_audio_briefings");
    $stats['briefings_generated'] = $stmt->fetch()['total'];
    
    // Recent activity
    $stmt = $pdo->query("
        SELECT DATE(created_at) as date, COUNT(*) as requests 
        FROM wp_requirements_api_log 
        WHERE created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date DESC
    ");
    $stats['api_requests_7_days'] = $stmt->fetchAll();
    
    // Last sync
    $stmt = $pdo->query("
        SELECT * FROM wp_notebooklm_sync_log 
        WHERE status = 'completed' 
        ORDER BY completed_at DESC LIMIT 1
    ");
    $stats['last_sync'] = $stmt->fetch();
    
    respond(['success' => true, 'stats' => $stats]);
}

// ============================================================================
// HANDLER: SYNC STATUS
// ============================================================================

function handleSyncStatus($pdo) {
    $stmt = $pdo->query("SELECT * FROM vw_recent_syncs");
    $syncs = $stmt->fetchAll();
    
    // Parse errors JSON
    foreach ($syncs as &$sync) {
        $sync['errors'] = json_decode($sync['errors_json'] ?? '[]', true);
        unset($sync['errors_json']);
    }
    
    respond(['success' => true, 'syncs' => $syncs]);
}

// ============================================================================
// HANDLER: TRIGGER SYNC
// ============================================================================

function handleTriggerSync($config) {
    $input = getJsonInput();
    $syncType = $input['type'] ?? 'notebooklm_full';
    
    $result = callN8nWebhook($config['webhooks']['notebooklm_sync'], [
        'syncType' => $syncType,
        'trigger' => 'api'
    ]);
    
    respond($result ?? ['success' => true, 'message' => 'Sync triggered']);
}

// ============================================================================
// HANDLER: LOG USAGE
// ============================================================================

function handleLogUsage($pdo) {
    $input = getJsonInput();
    
    $stmt = $pdo->prepare("
        INSERT INTO wp_requirements_api_log 
        (endpoint, method, lender_name, ip_address, user_agent, response_source, response_time_ms, status_code)
        VALUES (:endpoint, :method, :lender, :ip, :ua, :source, :time, :status)
    ");
    
    $stmt->execute([
        ':endpoint' => $input['endpoint'] ?? 'unknown',
        ':method' => $_SERVER['REQUEST_METHOD'],
        ':lender' => $input['lender_name'] ?? null,
        ':ip' => $_SERVER['REMOTE_ADDR'] ?? null,
        ':ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
        ':source' => $input['source'] ?? null,
        ':time' => $input['response_time_ms'] ?? null,
        ':status' => $input['status_code'] ?? 200
    ]);
    
    respond(['success' => true, 'logged' => true]);
}

// ============================================================================
// HELPER FUNCTIONS
// ============================================================================

function logApiUsage($pdo, $endpoint, $lenderName = null) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO wp_requirements_api_log (endpoint, method, lender_name, ip_address, user_agent)
            VALUES (:endpoint, :method, :lender, :ip, :ua)
        ");
        $stmt->execute([
            ':endpoint' => $endpoint,
            ':method' => $_SERVER['REQUEST_METHOD'],
            ':lender' => $lenderName,
            ':ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            ':ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)
        ]);
    } catch (Exception $e) {
        // Don't fail on logging errors
    }
}

function formatRequirements($data) {
    return [
        'creditScore' => [
            'min' => $data['credit_score_min'],
            'max' => $data['credit_score_max'],
            'notes' => $data['credit_score_notes']
        ],
        'timeInBusiness' => $data['time_in_business'],
        'revenue' => [
            'annual' => $data['annual_revenue_min'],
            'monthly' => $data['monthly_revenue_min']
        ],
        'loanDetails' => [
            'types' => $data['loan_types'] ? explode(',', $data['loan_types']) : [],
            'amountMin' => $data['loan_amount_min'],
            'amountMax' => $data['loan_amount_max'],
            'amountRange' => $data['loan_amount_min'] && $data['loan_amount_max'] 
                ? '$' . number_format($data['loan_amount_min']) . ' - $' . number_format($data['loan_amount_max'])
                : null,
            'rateMin' => $data['interest_rate_min'],
            'rateMax' => $data['interest_rate_max'],
            'termMin' => $data['term_length_min'],
            'termMax' => $data['term_length_max']
        ],
        'documentation' => $data['documentation_required'] 
            ? array_map('trim', explode(',', $data['documentation_required'])) 
            : [],
        'approvalTime' => $data['approval_time'],
        'fundingSpeed' => $data['funding_speed'],
        'collateralRequired' => $data['collateral_required'],
        'personalGuarantee' => $data['personal_guarantee'],
        'industryRestrictions' => $data['industry_restrictions'],
        'stateAvailability' => $data['state_availability'],
        'specialNotes' => $data['special_notes'],
        'pros' => $data['pros'],
        'cons' => $data['cons'],
        'website' => $data['website_url'],
        'phone' => $data['phone_number'],
        'confidence' => $data['confidence_score'],
        'source' => $data['source']
    ];
}

function getGenericRequirements() {
    return [
        'creditScore' => [
            'min' => 650,
            'max' => null,
            'notes' => 'Most business lenders require 650+ for traditional loans, 500+ for alternative financing'
        ],
        'timeInBusiness' => '1-2 years minimum',
        'revenue' => [
            'annual' => '$50,000 - $100,000 minimum',
            'monthly' => '$5,000 - $10,000 minimum'
        ],
        'documentation' => [
            'Business tax returns (1-3 years)',
            'Personal tax returns (1-2 years)',
            'Bank statements (3-6 months)',
            'Business financial statements',
            'Business license and formation documents'
        ],
        'approvalTime' => 'Varies by lender (24 hours to 3 weeks)',
        'note' => 'These are typical requirements. Contact the specific lender for exact criteria.'
    ];
}

function callN8nWebhook($url, $data, $timeout = 30) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_FOLLOWLOCATION => true
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        error_log("n8n webhook error: $error");
        return null;
    }
    
    if ($httpCode !== 200) {
        error_log("n8n webhook returned HTTP $httpCode");
        return null;
    }
    
    return json_decode($response, true);
}

function getJsonInput() {
    $input = json_decode(file_get_contents('php://input'), true);
    return is_array($input) ? $input : $_POST;
}

function respond($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

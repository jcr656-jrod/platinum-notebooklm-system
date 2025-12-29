-- ============================================================================
-- PLATINUM FUNDING GROUP - NOTEBOOKLM + LENDER REQUIREMENTS SYSTEM
-- Complete Database Schema
-- ============================================================================
-- Database: u442031809_dzXPV
-- Host: srv1999.hstgr.io
-- User: u442031809_YDIYx
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- TABLE 1: LENDER REQUIREMENTS (Scraped/Extracted Data)
-- ============================================================================
-- Stores actual bank requirements from web scraping and NotebookLM extraction

DROP TABLE IF EXISTS wp_lender_requirements;
CREATE TABLE wp_lender_requirements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lender_name VARCHAR(255) NOT NULL,
    lender_id INT NULL COMMENT 'FK to wp_jenni_lenders_master if matched',
    
    -- Credit Requirements
    credit_score_min INT NULL,
    credit_score_max INT NULL,
    credit_score_notes VARCHAR(500) NULL,
    
    -- Business Requirements
    time_in_business VARCHAR(100) NULL COMMENT 'e.g., "2 years", "6 months"',
    annual_revenue_min VARCHAR(100) NULL COMMENT 'e.g., "$100,000"',
    monthly_revenue_min VARCHAR(100) NULL COMMENT 'e.g., "$10,000"',
    
    -- Loan Details
    loan_types TEXT NULL COMMENT 'Comma-separated: SBA 7(a), Term Loan, LOC, MCA, etc.',
    loan_amount_min DECIMAL(15,2) NULL,
    loan_amount_max DECIMAL(15,2) NULL,
    interest_rate_min DECIMAL(5,2) NULL,
    interest_rate_max DECIMAL(5,2) NULL,
    term_length_min INT NULL COMMENT 'In months',
    term_length_max INT NULL COMMENT 'In months',
    
    -- Documentation
    documentation_required TEXT NULL COMMENT 'Comma-separated list',
    
    -- Approval Process
    approval_time VARCHAR(100) NULL COMMENT 'e.g., "24 hours", "2-3 weeks"',
    funding_speed VARCHAR(100) NULL,
    
    -- Additional Requirements
    collateral_required ENUM('yes', 'no', 'sometimes', 'unknown') DEFAULT 'unknown',
    personal_guarantee ENUM('yes', 'no', 'sometimes', 'unknown') DEFAULT 'unknown',
    industry_restrictions TEXT NULL,
    state_availability TEXT NULL COMMENT 'Comma-separated state codes or "all"',
    
    -- Extra Info
    special_notes TEXT NULL,
    pros TEXT NULL,
    cons TEXT NULL,
    website_url VARCHAR(500) NULL,
    phone_number VARCHAR(50) NULL,
    
    -- Source Tracking
    source ENUM('manual', 'web_scrape', 'notebooklm', 'api', 'user_submitted') DEFAULT 'web_scrape',
    source_urls TEXT NULL COMMENT 'JSON array of source URLs',
    confidence_score DECIMAL(3,2) NULL COMMENT '0.00-1.00 confidence in extracted data',
    
    -- Timestamps
    last_verified DATETIME NULL,
    last_updated DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    -- Indexes
    UNIQUE KEY uk_lender_name (lender_name),
    INDEX idx_credit_score (credit_score_min),
    INDEX idx_lender_id (lender_id),
    INDEX idx_source (source),
    INDEX idx_last_updated (last_updated),
    FULLTEXT INDEX ft_lender_search (lender_name, loan_types, special_notes)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 2: NOTEBOOKLM KNOWLEDGE BASE
-- ============================================================================
-- Stores extracted content from NotebookLM notebooks

DROP TABLE IF EXISTS wp_lender_knowledge_base;
CREATE TABLE wp_lender_knowledge_base (
    id INT AUTO_INCREMENT PRIMARY KEY,
    notebook_id VARCHAR(100) NOT NULL,
    notebook_title VARCHAR(255) NOT NULL,
    notebook_emoji VARCHAR(10) NULL,
    
    -- Content
    summary TEXT NULL,
    suggested_questions TEXT NULL COMMENT 'JSON array',
    
    -- Extracted Data (JSON)
    insights_json LONGTEXT NULL COMMENT 'JSON array of AI conversation insights',
    flash_cards_json LONGTEXT NULL COMMENT 'JSON array of Q&A flash cards',
    briefings_json LONGTEXT NULL COMMENT 'JSON array of briefing documents',
    sources_json LONGTEXT NULL COMMENT 'JSON array of source documents with URLs',
    
    -- Audio/Video
    audio_urls_json LONGTEXT NULL COMMENT 'JSON array of audio overview URLs',
    video_urls_json LONGTEXT NULL COMMENT 'JSON array of video overview URLs',
    
    -- Metadata
    source_count INT DEFAULT 0,
    conversation_count INT DEFAULT 0,
    flash_card_count INT DEFAULT 0,
    
    -- Timestamps
    extracted_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    -- Indexes
    UNIQUE KEY uk_notebook_id (notebook_id),
    INDEX idx_notebook_title (notebook_title),
    INDEX idx_extracted_at (extracted_at),
    FULLTEXT INDEX ft_summary (summary)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 3: AUDIO BRIEFINGS
-- ============================================================================
-- Stores generated audio scripts for clients

DROP TABLE IF EXISTS wp_lender_audio_briefings;
CREATE TABLE wp_lender_audio_briefings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    
    -- Client Info
    client_name VARCHAR(255) NULL,
    client_email VARCHAR(255) NULL,
    client_phone VARCHAR(50) NULL,
    
    -- Credit Profile
    credit_score INT NULL,
    bureau ENUM('TU', 'EX', 'EQ', 'ALL') DEFAULT 'TU',
    eq_score INT NULL,
    ex_score INT NULL,
    tu_score INT NULL,
    
    -- Location & Type
    state_code CHAR(2) NULL,
    lender_type ENUM('BUSINESS', 'MORTGAGE', 'BOTH') DEFAULT 'BUSINESS',
    funding_goal TEXT NULL,
    funding_amount DECIMAL(15,2) NULL,
    
    -- Generated Content
    audio_script LONGTEXT NULL,
    audio_script_enhanced LONGTEXT NULL COMMENT 'Gemini-enhanced version',
    lenders_included_json LONGTEXT NULL COMMENT 'JSON array of lenders in briefing',
    
    -- Stats
    lender_count INT DEFAULT 0,
    script_word_count INT DEFAULT 0,
    estimated_duration VARCHAR(50) NULL,
    
    -- Audio File (if generated)
    audio_url VARCHAR(500) NULL,
    audio_duration_seconds INT NULL,
    
    -- Tracking
    gemini_enhanced BOOLEAN DEFAULT FALSE,
    sent_to_client BOOLEAN DEFAULT FALSE,
    sent_at DATETIME NULL,
    opened_at DATETIME NULL,
    
    -- Timestamps
    generated_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    -- Indexes
    INDEX idx_client_email (client_email),
    INDEX idx_generated_at (generated_at),
    INDEX idx_state_score (state_code, credit_score),
    INDEX idx_lender_type (lender_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 4: TRAINING CONTENT
-- ============================================================================
-- Structured learning content from NotebookLM for staff training

DROP TABLE IF EXISTS wp_lender_training_content;
CREATE TABLE wp_lender_training_content (
    id INT AUTO_INCREMENT PRIMARY KEY,
    
    -- Categorization
    category VARCHAR(100) NOT NULL COMMENT 'credit_basics, lender_products, sba_loans, etc.',
    subcategory VARCHAR(100) NULL,
    
    -- Content
    title VARCHAR(255) NOT NULL,
    question TEXT NULL,
    answer TEXT NULL,
    explanation TEXT NULL,
    
    -- Source
    source_notebook_id VARCHAR(100) NULL,
    source_url VARCHAR(500) NULL,
    
    -- Difficulty & Tags
    difficulty_level ENUM('beginner', 'intermediate', 'advanced') DEFAULT 'beginner',
    tags VARCHAR(500) NULL COMMENT 'Comma-separated tags',
    
    -- Engagement
    views INT DEFAULT 0,
    helpful_votes INT DEFAULT 0,
    not_helpful_votes INT DEFAULT 0,
    
    -- Status
    is_active BOOLEAN DEFAULT TRUE,
    is_featured BOOLEAN DEFAULT FALSE,
    
    -- Timestamps
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    -- Indexes
    INDEX idx_category (category),
    INDEX idx_difficulty (difficulty_level),
    INDEX idx_is_active (is_active),
    FULLTEXT INDEX ft_content (title, question, answer)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 5: SYNC LOG
-- ============================================================================
-- Track NotebookLM and scraping sync operations

DROP TABLE IF EXISTS wp_notebooklm_sync_log;
CREATE TABLE wp_notebooklm_sync_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    
    -- Sync Info
    sync_type ENUM('notebooklm_full', 'notebooklm_incremental', 'requirements_scrape', 'batch_scrape') DEFAULT 'notebooklm_full',
    trigger_source ENUM('scheduled', 'manual', 'webhook', 'api') DEFAULT 'scheduled',
    
    -- Stats
    notebooks_processed INT DEFAULT 0,
    lenders_scraped INT DEFAULT 0,
    insights_extracted INT DEFAULT 0,
    flash_cards_extracted INT DEFAULT 0,
    requirements_updated INT DEFAULT 0,
    
    -- Errors
    errors_count INT DEFAULT 0,
    errors_json LONGTEXT NULL COMMENT 'JSON array of any errors encountered',
    
    -- External IDs
    apify_run_id VARCHAR(100) NULL,
    n8n_execution_id VARCHAR(100) NULL,
    
    -- Timing
    started_at DATETIME NOT NULL,
    completed_at DATETIME NULL,
    duration_seconds INT NULL,
    
    -- Status
    status ENUM('running', 'completed', 'failed', 'partial') DEFAULT 'running',
    status_message TEXT NULL,
    
    -- Indexes
    INDEX idx_sync_type (sync_type),
    INDEX idx_status (status),
    INDEX idx_started_at (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- TABLE 6: API USAGE LOG
-- ============================================================================
-- Track API calls for rate limiting and analytics

DROP TABLE IF EXISTS wp_requirements_api_log;
CREATE TABLE wp_requirements_api_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    
    -- Request Info
    endpoint VARCHAR(100) NOT NULL,
    method ENUM('GET', 'POST', 'PUT', 'DELETE') DEFAULT 'GET',
    lender_name VARCHAR(255) NULL,
    
    -- Source
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(500) NULL,
    api_key VARCHAR(100) NULL,
    subscriber_id INT NULL,
    
    -- Response
    response_source ENUM('cache', 'database', 'web_scrape', 'notebooklm', 'error') NULL,
    response_time_ms INT NULL,
    status_code INT DEFAULT 200,
    
    -- Timestamp
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    -- Indexes
    INDEX idx_endpoint (endpoint),
    INDEX idx_lender_name (lender_name),
    INDEX idx_created_at (created_at),
    INDEX idx_api_key (api_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- VIEWS
-- ============================================================================

-- Recent Knowledge Overview
CREATE OR REPLACE VIEW vw_recent_knowledge AS
SELECT 
    notebook_id,
    notebook_title,
    notebook_emoji,
    LEFT(summary, 200) as summary_preview,
    source_count,
    conversation_count,
    flash_card_count,
    extracted_at
FROM wp_lender_knowledge_base
ORDER BY extracted_at DESC
LIMIT 20;

-- Training Content by Category
CREATE OR REPLACE VIEW vw_training_by_category AS
SELECT 
    category,
    COUNT(*) as content_count,
    SUM(views) as total_views,
    SUM(helpful_votes) as total_helpful,
    AVG(helpful_votes) as avg_helpful
FROM wp_lender_training_content
WHERE is_active = TRUE
GROUP BY category
ORDER BY content_count DESC;

-- Requirements Coverage
CREATE OR REPLACE VIEW vw_requirements_coverage AS
SELECT 
    source,
    COUNT(*) as total_lenders,
    SUM(CASE WHEN credit_score_min IS NOT NULL THEN 1 ELSE 0 END) as has_credit_score,
    SUM(CASE WHEN time_in_business IS NOT NULL THEN 1 ELSE 0 END) as has_time_in_business,
    SUM(CASE WHEN annual_revenue_min IS NOT NULL THEN 1 ELSE 0 END) as has_revenue,
    SUM(CASE WHEN documentation_required IS NOT NULL THEN 1 ELSE 0 END) as has_docs,
    AVG(confidence_score) as avg_confidence
FROM wp_lender_requirements
GROUP BY source;

-- Recent Sync Status
CREATE OR REPLACE VIEW vw_recent_syncs AS
SELECT 
    id,
    sync_type,
    trigger_source,
    notebooks_processed,
    lenders_scraped,
    requirements_updated,
    errors_count,
    status,
    started_at,
    completed_at,
    duration_seconds
FROM wp_notebooklm_sync_log
ORDER BY started_at DESC
LIMIT 50;

-- ============================================================================
-- SEED DATA - Training Content Categories
-- ============================================================================

INSERT IGNORE INTO wp_lender_training_content 
(category, subcategory, title, question, answer, difficulty_level, tags) 
VALUES
-- Credit Basics
('credit_basics', 'scores', 'Understanding Credit Score Ranges', 
 'What credit score do most business lenders require?', 
 'Most traditional business lenders require a minimum score of 650-680. SBA loans typically need 680+. Alternative lenders like MCAs may accept scores as low as 500-550, but with higher rates. For the best terms and lowest rates, aim for 720+.',
 'beginner', 'credit score,basics,requirements'),

('credit_basics', 'bureaus', 'Credit Bureaus Explained', 
 'Which credit bureau do most business lenders pull from?', 
 'It varies by lender and region. TransUnion (TU) and Experian (EX) are most common for business credit decisions. Equifax (EQ) is often used for personal credit checks. Some lenders pull from multiple bureaus or use a tri-merge report. Knowing which bureau a lender uses can help you strategically apply based on your strongest score.',
 'intermediate', 'bureaus,transunion,experian,equifax'),

-- Lender Products
('lender_products', 'credit_cards', '0% APR Business Credit Cards', 
 'How does 0% APR work for business credit cards?', 
 'Many business credit cards offer promotional 0% APR periods ranging from 12-21 months on purchases and/or balance transfers. During this period, you can carry a balance without paying interest. After the promotional period ends, the standard APR (typically 18-26%) applies to any remaining balance. This is ideal for large purchases, inventory, or consolidating higher-interest debt.',
 'beginner', 'apr,interest,credit cards,0 percent'),

('lender_products', 'sba', 'SBA 7(a) Loan Requirements', 
 'What are the requirements for an SBA 7(a) loan?', 
 'SBA 7(a) loans require: 1) Minimum 680 credit score (SBSS score of 165+), 2) 2+ years in business (startups rarely qualify), 3) Demonstrated ability to repay, 4) Owner must have 20%+ equity, 5) No recent bankruptcies or defaults, 6) Business must operate for profit in the US. Loan amounts range from $50,000 to $5 million with terms up to 25 years for real estate.',
 'intermediate', 'sba,7a,government loans,requirements'),

('lender_products', 'mca', 'Merchant Cash Advances Explained', 
 'What is a Merchant Cash Advance and how does it work?', 
 'A Merchant Cash Advance (MCA) is not technically a loan - it is a purchase of your future receivables at a discount. You receive a lump sum and repay through a percentage of daily credit card sales or fixed daily/weekly ACH withdrawals. MCAs use factor rates (typically 1.2-1.5) instead of APR. A $100,000 advance with 1.3 factor rate means you repay $130,000. MCAs have fast funding (24-48 hours) but are expensive - effective APRs can exceed 50-150%.',
 'intermediate', 'mca,merchant cash advance,factor rate'),

-- Documentation
('documentation', 'tax_returns', 'Tax Returns Requirements', 
 'How many years of tax returns do lenders typically require?', 
 'Most traditional lenders and SBA loans require 2-3 years of business and personal tax returns. Some alternative lenders only need 1 year or may accept bank statements instead. For startups under 2 years, lenders may accept projected financials, but options are limited. Having clean, organized tax returns with consistent or growing revenue significantly improves approval odds.',
 'beginner', 'documentation,tax returns,requirements'),

('documentation', 'bank_statements', 'Bank Statement Requirements', 
 'How many months of bank statements do lenders need?', 
 'Requirements vary: Traditional banks typically want 3-6 months. SBA lenders need 3 months minimum. Alternative/online lenders often accept 3-4 months. MCA providers may only need 2-3 months. Lenders analyze: average daily balance, monthly deposits, NSFs/overdrafts, and deposit patterns. Consistent deposits and healthy balances improve approval chances.',
 'beginner', 'bank statements,documentation,requirements');

-- ============================================================================
-- COMPLETION
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 1;

-- Verify tables created
SELECT 'Schema installation complete!' as status;
SELECT TABLE_NAME, TABLE_ROWS 
FROM information_schema.TABLES 
WHERE TABLE_SCHEMA = DATABASE() 
AND TABLE_NAME LIKE 'wp_lender%' OR TABLE_NAME LIKE 'wp_notebooklm%' OR TABLE_NAME LIKE 'wp_requirements%';

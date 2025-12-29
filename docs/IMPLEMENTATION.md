# Platinum Funding Group
# NotebookLM + Lender Requirements System
## Complete Implementation Guide

---

# 📋 Table of Contents

1. [System Overview](#system-overview)
2. [Architecture](#architecture)
3. [Database Setup](#database-setup)
4. [n8n Workflows](#n8n-workflows)
5. [API Reference](#api-reference)
6. [Frontend Integration](#frontend-integration)
7. [Configuration](#configuration)
8. [Deployment Checklist](#deployment-checklist)
9. [Troubleshooting](#troubleshooting)

---

# 🎯 System Overview

This system integrates **Google NotebookLM** with your lender database to provide:

| Feature | Description |
|---------|-------------|
| **Knowledge Sync** | Daily extraction of insights from NotebookLM notebooks |
| **Requirements Lookup** | Real-time lender requirements via web scraping + caching |
| **Enhanced Jenni AI** | Chat powered by DB + NotebookLM + Training content |
| **Audio Briefings** | Podcast-style client briefings with Gemini enhancement |
| **Batch Scraping** | Weekly automated requirements population |

### Data Flow

```
┌─────────────────────────────────────────────────────────────────┐
│                        DATA SOURCES                              │
├─────────────────────────────────────────────────────────────────┤
│  NotebookLM Notebooks  │  Web Search (Apify)  │  Lender DB     │
└───────────┬────────────┴──────────┬───────────┴───────┬────────┘
            │                       │                    │
            ▼                       ▼                    ▼
┌─────────────────────────────────────────────────────────────────┐
│                        n8n WORKFLOWS                             │
├─────────────────────────────────────────────────────────────────┤
│  01-Knowledge-Sync  │  02-Requirements  │  03-Chat  │  04-Audio │
└───────────┬─────────┴────────┬──────────┴─────┬─────┴─────┬─────┘
            │                  │                │           │
            ▼                  ▼                ▼           ▼
┌─────────────────────────────────────────────────────────────────┐
│                        MySQL DATABASE                            │
├─────────────────────────────────────────────────────────────────┤
│  wp_lender_knowledge_base  │  wp_lender_requirements            │
│  wp_lender_training_content │  wp_lender_audio_briefings        │
└───────────┬─────────────────┴───────────────────────────────────┘
            │
            ▼
┌─────────────────────────────────────────────────────────────────┐
│                        PHP API                                   │
├─────────────────────────────────────────────────────────────────┤
│  requirements-api.php (all endpoints)                           │
└───────────┬─────────────────────────────────────────────────────┘
            │
            ▼
┌─────────────────────────────────────────────────────────────────┐
│                        FRONTEND                                  │
├─────────────────────────────────────────────────────────────────┤
│  Jenni AI Dashboard  │  Staff Portal  │  Client Briefings       │
└─────────────────────────────────────────────────────────────────┘
```

---

# 🏗️ Architecture

## Components

### 1. Database (MySQL)
- **Host:** srv1999.hstgr.io
- **Database:** u442031809_dzXPV
- **Tables:** 6 new tables for knowledge, requirements, training, briefings, sync logs

### 2. n8n Workflows (5 workflows)
- **Host:** jcr656.app.n8n.cloud
- **Workflows:** Knowledge sync, requirements lookup, enhanced chat, audio briefings, batch scraper

### 3. PHP API
- **Location:** platinumfunding.io/requirements-api.php
- **Endpoints:** 10+ endpoints for all operations

### 4. External Services
- **Apify:** Google search scraping, NotebookLM export
- **Gemini AI:** Data extraction, script enhancement
- **Google App Password:** NotebookLM authentication

---

# 💾 Database Setup

## Step 1: Run Schema

```bash
mysql -h srv1999.hstgr.io -u u442031809_YDIYx -p'Chewy011!1956' u442031809_dzXPV < database/schema.sql
```

## Tables Created

| Table | Purpose | Key Fields |
|-------|---------|------------|
| `wp_lender_requirements` | Cached/scraped lender requirements | credit_score_min, time_in_business, documentation |
| `wp_lender_knowledge_base` | NotebookLM extracted content | insights_json, flash_cards_json, summary |
| `wp_lender_training_content` | Q&A training material | category, question, answer |
| `wp_lender_audio_briefings` | Generated audio scripts | client_name, audio_script, lenders_json |
| `wp_notebooklm_sync_log` | Sync operation tracking | sync_type, status, notebooks_processed |
| `wp_requirements_api_log` | API usage tracking | endpoint, lender_name, response_source |

## Views Created

- `vw_recent_knowledge` - Latest notebook extractions
- `vw_training_by_category` - Training content stats
- `vw_requirements_coverage` - Requirements data quality
- `vw_recent_syncs` - Sync operation history

---

# ⚙️ n8n Workflows

## Workflow 1: NotebookLM Knowledge Sync

**File:** `01-notebooklm-knowledge-sync.json`

**Purpose:** Daily extraction of knowledge from NotebookLM notebooks

**Trigger:** 
- Scheduled: Daily at 6 AM
- Webhook: `POST /webhook/notebooklm-sync`

**Flow:**
```
Schedule/Webhook → Apify NotebookLM Export → Wait for Completion →
Get Dataset → Process Notebooks → Save to MySQL → Log Sync
```

**What It Extracts:**
- Notebook summaries
- Conversation insights
- Flash cards (Q&A)
- Briefing documents
- Audio/video URLs
- Source documents

---

## Workflow 2: Lender Requirements Lookup

**File:** `02-lender-requirements-lookup.json`

**Purpose:** Get requirements for specific lender (cache-first, scrape fallback)

**Webhook:** `POST /webhook/lender-requirements`

**Request:**
```json
{
  "lenderName": "Chase Bank",
  "forceRefresh": false
}
```

**Response:**
```json
{
  "success": true,
  "source": "database",
  "cached": true,
  "lenderName": "Chase Bank",
  "requirements": {
    "creditScore": {"min": 680, "max": null},
    "timeInBusiness": "2 years",
    "revenue": {"annual": "$100,000"},
    "documentation": ["Tax returns", "Bank statements"],
    "approvalTime": "1-2 weeks"
  },
  "website": "https://chase.com/business"
}
```

**Flow:**
```
Webhook → Parse Request → Check Database →
  ├─ Found & Fresh → Return Cached
  └─ Not Found → Apify Google Search → Gemini Extract → Save → Return
```

---

## Workflow 3: Jenni AI Enhanced Chat

**File:** `03-jenni-ai-enhanced-chat.json`

**Purpose:** Chat combining lender DB + NotebookLM knowledge + training content

**Webhook:** `POST /webhook/jenni-chat-enhanced`

**Request:**
```json
{
  "message": "What are the best 0% APR business cards for 720 score in Florida?",
  "lenderType": "BUSINESS",
  "state": "FL",
  "creditScore": 720
}
```

**Response:**
```json
{
  "success": true,
  "response": "Great news! With your 720 score in FL, you qualify for...",
  "lenders": [...],
  "count": 47,
  "context": {
    "hasKnowledgeContext": true,
    "hasTrainingContext": true
  }
}
```

---

## Workflow 4: Audio Briefing Generator

**File:** `04-audio-briefing-generator.json`

**Purpose:** Generate podcast-style funding briefings for clients

**Webhook:** `POST /webhook/generate-audio-briefing`

**Request:**
```json
{
  "clientName": "John Smith",
  "creditScore": 720,
  "bureau": "TU",
  "state": "FL",
  "lenderType": "BUSINESS",
  "fundingGoal": "equipment financing",
  "email": "john@example.com"
}
```

**Response:**
```json
{
  "success": true,
  "audioScript": "[HOST - SARAH]\nWelcome to your personalized...",
  "topLenders": [...],
  "estimatedDuration": "3 minutes"
}
```

---

## Workflow 5: Batch Requirements Scraper

**File:** `05-batch-requirements-scraper.json`

**Purpose:** Automatically populate requirements for lenders missing data

**Trigger:**
- Scheduled: Weekly
- Webhook: `POST /webhook/batch-scrape-requirements`

**Behavior:**
1. Finds lenders without requirements (or stale data)
2. Processes 25 lenders per run
3. Google search → Gemini extract → Save
4. Rate-limited to avoid API abuse

---

# 📡 API Reference

## Base URL
```
https://platinumfunding.io/requirements-api.php
```

## Endpoints

### Get Lender Requirements
```
GET ?action=requirements&lender=Chase Bank
GET ?action=requirements&lender=Chase Bank&force_refresh=true
```

### Search All Content
```
GET ?action=search&q=0% APR business cards
GET ?action=search&q=SBA loan&type=requirements
```

### Training Content
```
GET ?action=training
GET ?action=training&category=credit_basics
GET ?action=training&difficulty=beginner&featured=true
```

### Knowledge Base
```
GET ?action=knowledge
GET ?action=knowledge&notebook_id=abc123
```

### Audio Briefings
```
GET ?action=briefing&id=123
GET ?action=briefing&email=john@example.com

POST ?action=generate_briefing
Body: {"clientName": "John", "creditScore": 720, "state": "FL"}
```

### System Status
```
GET ?action=stats
GET ?action=sync_status
POST ?action=trigger_sync (type: notebooklm_full | batch_scrape)
```

---

# 🎨 Frontend Integration

## Update Jenni AI Dashboard

Add this JavaScript to handle requirements lookup:

```javascript
async function getLenderRequirements(lenderName, button, lenderId) {
    const section = document.getElementById('requirements-' + lenderId);
    const content = document.getElementById('requirements-content-' + lenderId);
    
    button.classList.add('loading');
    button.innerHTML = '⏳ Loading...';
    section.style.display = 'block';
    
    try {
        const response = await fetch(
            `https://platinumfunding.io/requirements-api.php?action=requirements&lender=${encodeURIComponent(lenderName)}`
        );
        const data = await response.json();
        
        if (data.success) {
            const req = data.requirements;
            content.innerHTML = `
                <div class="requirements-card">
                    <h4>📋 ${data.lenderName} Requirements</h4>
                    <div class="req-grid">
                        <div class="req-item">
                            <span class="req-label">Credit Score</span>
                            <span class="req-value">${req.creditScore?.min || 'N/A'}+</span>
                        </div>
                        <div class="req-item">
                            <span class="req-label">Time in Business</span>
                            <span class="req-value">${req.timeInBusiness || 'N/A'}</span>
                        </div>
                        <div class="req-item">
                            <span class="req-label">Annual Revenue</span>
                            <span class="req-value">${req.revenue?.annual || 'N/A'}</span>
                        </div>
                        <div class="req-item">
                            <span class="req-label">Approval Time</span>
                            <span class="req-value">${req.approvalTime || 'N/A'}</span>
                        </div>
                    </div>
                    ${req.documentation?.length ? `
                        <div class="req-docs">
                            <strong>Documentation Required:</strong>
                            <ul>${req.documentation.map(d => `<li>${d}</li>`).join('')}</ul>
                        </div>
                    ` : ''}
                    ${data.website ? `<a href="${data.website}" target="_blank" class="btn-website">🌐 Visit Website</a>` : ''}
                    <small class="req-source">Source: ${data.source} | Updated: ${new Date(data.lastUpdated).toLocaleDateString()}</small>
                </div>
            `;
        } else {
            content.innerHTML = `<p class="error">❌ ${data.error || 'Could not load requirements'}</p>`;
        }
    } catch (error) {
        content.innerHTML = `<p class="error">❌ Error loading requirements</p>`;
    } finally {
        button.classList.remove('loading');
        button.innerHTML = '📋 Requirements';
    }
}
```

---

# 🔧 Configuration

## Required Credentials

### n8n Credentials to Create

| Name | Type | Values |
|------|------|--------|
| Platinum Funding MySQL | MySQL | host: srv1999.hstgr.io, db: u442031809_dzXPV, user: u442031809_YDIYx, pass: Chewy011!1956 |
| Google NotebookLM | Generic | email: YOUR_GMAIL, appPassword: GOOGLE_APP_PASSWORD |

### API Keys (Already in Workflows)

| Service | Key | Location |
|---------|-----|----------|
| Apify | apify_api_KoBfWaFOxPSNS4t4PAtWQ1erBQRp663ns2f9 | Hardcoded in workflows |
| Gemini | AIzaSyBQJKQIiexeLvuKOBWqlCvdWqG2lJVRO8o | Hardcoded in workflows |

### Google App Password Setup

1. Go to https://myaccount.google.com/apppasswords
2. Enable 2FA if not already enabled
3. Create App Password for "NotebookLM Export"
4. Save 16-character password
5. Add to n8n credential

---

# ✅ Deployment Checklist

## Phase 1: Database
- [ ] Run schema.sql on production database
- [ ] Verify all 6 tables created
- [ ] Verify all 4 views created
- [ ] Check seed data in training_content table

## Phase 2: n8n Workflows
- [ ] Import all 5 JSON workflow files
- [ ] Create MySQL credential
- [ ] Create Google credential (for NotebookLM)
- [ ] Replace MYSQL_CREDENTIAL_ID in all workflows
- [ ] Activate all workflows
- [ ] Test each webhook manually

## Phase 3: PHP API
- [ ] Upload requirements-api.php to server
- [ ] Test: ?action=stats
- [ ] Test: ?action=requirements&lender=Chase
- [ ] Verify CORS headers working

## Phase 4: Frontend
- [ ] Add getLenderRequirements() function
- [ ] Update lender cards with requirements button
- [ ] Test requirements lookup
- [ ] Test chat with enhanced context

## Phase 5: NotebookLM Setup
- [ ] Create NotebookLM notebooks for lender categories
- [ ] Upload lender documentation
- [ ] Generate flash cards
- [ ] Trigger first sync
- [ ] Verify data in knowledge_base table

---

# 🔍 Troubleshooting

## Apify Export Fails
- Check Google App Password is valid
- Verify 2FA enabled on Google account
- Check Apify token not expired

## Requirements Not Found
- Verify lender name spelling
- Check database has lender
- Try force_refresh=true
- Check n8n execution logs

## Gemini Extraction Empty
- Check Gemini API key active
- Verify search returned results
- Check rate limits not exceeded

## Chat Returns Generic Response
- Verify knowledge_base has data
- Check training_content populated
- Review lender_state_bureau for matches

## Audio Briefing Empty
- Verify state/score has matching lenders
- Check Gemini response parsing
- Review n8n workflow execution

---

# 📞 Support

- **n8n Issues:** jcr656.app.n8n.cloud/executions
- **Database:** Hostinger phpMyAdmin
- **API Logs:** wp_requirements_api_log table
- **Sync History:** wp_notebooklm_sync_log table

---

*Document Version: 1.0*
*Last Updated: December 28, 2025*
*System: Platinum Funding Group - NotebookLM Integration*

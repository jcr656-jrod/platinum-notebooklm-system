#!/bin/bash
# ============================================================================
# GITHUB SETUP SCRIPT - Run this on your local machine
# ============================================================================

# Your GitHub credentials
GITHUB_USER="jcr656-jrod"
GITHUB_TOKEN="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"
REPO_NAME="platinum-notebooklm-system"

echo "🔄 Creating GitHub repository..."

# Create the repository
curl -X POST \
  -H "Authorization: token $GITHUB_TOKEN" \
  -H "Accept: application/vnd.github.v3+json" \
  https://api.github.com/user/repos \
  -d "{\"name\":\"$REPO_NAME\",\"description\":\"NotebookLM + Lender Requirements System - n8n workflows, PHP API, MySQL schema\",\"private\":false}"

echo ""
echo "🔄 Setting up local git..."

# Navigate to folder (adjust path as needed)
cd /path/to/platinum-notebooklm-complete

# Configure git
git config user.email "jc656@gmail.com"
git config user.name "jROD"

# Initialize and commit if not already done
git init 2>/dev/null
git add -A
git commit -m "Complete NotebookLM + Lender Requirements System" 2>/dev/null || echo "Already committed"

# Set remote and push
git remote remove origin 2>/dev/null
git remote add origin "https://${GITHUB_USER}:${GITHUB_TOKEN}@github.com/${GITHUB_USER}/${REPO_NAME}.git"
git branch -M main
git push -u origin main --force

echo ""
echo "✅ Done! Repository URL: https://github.com/${GITHUB_USER}/${REPO_NAME}"

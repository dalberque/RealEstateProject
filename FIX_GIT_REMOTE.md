# Fix Git Remote Error

## Problem
Your Git remote is pointing to the wrong repository:
- Current remote: `https://github.com/dalberque/My-Portfolio.git`
- You're trying to push: RealEstateProject
- Error: Permission denied (403)

## Solution

### Step 1: Remove the Wrong Remote

```bash
git remote remove origin
```

### Step 2: Create Your GitHub Repository

1. Go to https://github.com/new
2. Repository name: `RealEstateProject` (or your preferred name)
3. Description: "Real Estate Management System"
4. Choose Public or Private
5. **DO NOT** initialize with README (we already have one)
6. Click "Create repository"

### Step 3: Add the Correct Remote

Replace `YOUR_USERNAME` with your actual GitHub username:

```bash
git remote add origin https://github.com/YOUR_USERNAME/RealEstateProject.git
```

### Step 4: Verify Remote

```bash
git remote -v
```

You should see:
```
origin  https://github.com/YOUR_USERNAME/RealEstateProject.git (fetch)
origin  https://github.com/YOUR_USERNAME/RealEstateProject.git (push)
```

### Step 5: Push to GitHub

```bash
git push -u origin main
```

## If You Still Get Authentication Errors

### Option 1: Use Personal Access Token

1. Go to GitHub: Settings > Developer settings > Personal access tokens > Tokens (classic)
2. Click "Generate new token (classic)"
3. Give it a name like "RealEstateProject"
4. Select scopes: `repo` (full control of private repositories)
5. Click "Generate token"
6. Copy the token (you won't see it again!)

When pushing, use:
- Username: Your GitHub username
- Password: The token (not your GitHub password)

### Option 2: Update Remote URL with Token

```bash
# Replace YOUR_USERNAME and YOUR_TOKEN
git remote set-url origin https://YOUR_TOKEN@github.com/YOUR_USERNAME/RealEstateProject.git
```

### Option 3: Use SSH (Recommended for Long-term)

1. Generate SSH key (if you don't have one):
```bash
ssh-keygen -t ed25519 -C "your_email@example.com"
```

2. Add to GitHub:
   - Copy your public key: `cat ~/.ssh/id_ed25519.pub`
   - Go to GitHub: Settings > SSH and GPG keys > New SSH key
   - Paste the key and save

3. Update remote to use SSH:
```bash
git remote set-url origin git@github.com:YOUR_USERNAME/RealEstateProject.git
```

4. Push:
```bash
git push -u origin main
```

## Quick Fix Commands (Copy & Paste)

```bash
# Remove wrong remote
git remote remove origin

# Add correct remote (REPLACE YOUR_USERNAME)
git remote add origin https://github.com/YOUR_USERNAME/RealEstateProject.git

# Verify
git remote -v

# Push
git push -u origin main
```


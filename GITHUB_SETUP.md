# GitHub Setup Instructions

Follow these steps to push your Real Estate Management System to GitHub.

## Step 1: Create a GitHub Repository

1. Go to [GitHub](https://github.com) and sign in
2. Click the **"+"** icon in the top right corner
3. Select **"New repository"**
4. Fill in the repository details:
   - **Repository name**: `RealEstateProject` (or your preferred name)
   - **Description**: "A comprehensive web-based real estate management system"
   - **Visibility**: Choose Public or Private
   - **DO NOT** initialize with README, .gitignore, or license (we already have these)
5. Click **"Create repository"**

## Step 2: Initialize Git (if not already done)

```bash
cd /Applications/XAMPP/xamppfiles/htdocs/RealEstateProject
git init
```

## Step 3: Add Files to Git

```bash
# Add all files (respecting .gitignore)
git add .

# Check what will be committed
git status
```

## Step 4: Create Initial Commit

```bash
git commit -m "Initial commit: Real Estate Management System

- Complete admin, agent, and client dashboards
- Property, agent, and client management
- Offer and transaction management
- System settings and configuration
- Multi-role authentication
- Currency formatting in UGX"
```

## Step 5: Add GitHub Remote

Replace `YOUR_USERNAME` with your GitHub username:

```bash
git remote add origin https://github.com/YOUR_USERNAME/RealEstateProject.git
```

Or if you prefer SSH:

```bash
git remote add origin git@github.com:YOUR_USERNAME/RealEstateProject.git
```

## Step 6: Push to GitHub

```bash
# Push to main branch (or master if that's your default)
git branch -M main
git push -u origin main
```

If you get authentication errors, you may need to:
- Use a Personal Access Token instead of password
- Set up SSH keys for GitHub
- Use GitHub CLI

## Step 7: Verify

1. Go to your GitHub repository page
2. Verify all files are uploaded
3. Check that `config.php` is NOT in the repository (it's in .gitignore)
4. Verify `config.example.php` is present

## Important Notes

### Before Pushing

1. **Never commit `config.php`** - It contains sensitive database credentials
   - The `.gitignore` file is configured to exclude it
   - Use `config.example.php` as a template

2. **Review what you're committing**:
   ```bash
   git status
   git diff
   ```

3. **Don't commit sensitive data**:
   - Database passwords
   - API keys
   - Personal information
   - Uploaded files (already in .gitignore)

### After Pushing

1. Update the README.md with your actual GitHub repository URL
2. Add a LICENSE file if needed
3. Consider adding:
   - Issue templates
   - Pull request templates
   - GitHub Actions for CI/CD

## Troubleshooting

### Authentication Issues

If you get authentication errors:

**Option 1: Use Personal Access Token**
1. Go to GitHub Settings > Developer settings > Personal access tokens
2. Generate a new token with `repo` permissions
3. Use the token as your password when pushing

**Option 2: Use SSH**
```bash
# Generate SSH key (if you don't have one)
ssh-keygen -t ed25519 -C "your_email@example.com"

# Add to GitHub: Settings > SSH and GPG keys > New SSH key
# Then use SSH URL for remote
git remote set-url origin git@github.com:YOUR_USERNAME/RealEstateProject.git
```

### Large Files

If you have large files in `uploads/`, they're already excluded by `.gitignore`. If you need to track them:

```bash
# Remove from git cache if already tracked
git rm -r --cached uploads/
git commit -m "Remove uploads from tracking"
```

## Future Updates

To push future changes:

```bash
# Stage changes
git add .

# Commit with descriptive message
git commit -m "Description of changes"

# Push to GitHub
git push origin main
```

## Repository Settings

After pushing, consider:
1. Adding repository description
2. Adding topics/tags (php, mysql, real-estate, web-app)
3. Enabling GitHub Pages (if needed)
4. Setting up branch protection rules
5. Adding collaborators

---

**Need Help?** Check GitHub's documentation: https://docs.github.com


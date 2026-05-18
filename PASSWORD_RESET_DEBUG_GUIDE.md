# Password Reset Debugging Guide

## What Was Fixed

### Issue #1: Whitespace in Token
**Problem**: Email clients (Gmail, Outlook) sometimes add whitespace when clicking links, causing token validation to fail.
**Fix**: Added `trim()` to remove leading/trailing whitespace from token.
```php
$token = trim($_GET['token'] ?? ($_POST['token'] ?? ''));
```

### Issue #2: No Debug Logging
**Problem**: Impossible to diagnose where validation fails.
**Fix**: Added comprehensive error logging at each step.
- Token received and length logged
- Token validation success/failure logged
- User lookup logged
- Token expiry status logged

### Issue #3: Time Zone Issues
**Problem**: Using `NOW()` in database queries can have timezone mismatches.
**Fix**: Changed to `UTC_TIMESTAMP()` for consistent time comparison.
```php
// OLD: reset_token_expiry > NOW()
// NEW: reset_token_expiry > UTC_TIMESTAMP()
$stmt = $pdo->prepare("SELECT id, email FROM users WHERE reset_token_hash=? AND reset_token_expiry > UTC_TIMESTAMP() LIMIT 1");
```

### Issue #4: Token Reuse
**Problem**: If someone got a token, they could use it unlimited times (bad security).
**Fix**: Token is immediately set to NULL after successful password change.

### Issue #5: Better Error Messages
**Problem**: Generic "invalid or expired" message - hard to know what went wrong.
**Fix**: Now shows:
- "No reset token provided." - if token is missing
- "Invalid reset token format." - if token format is wrong
- "This reset link has expired." - if token exists but is expired
- "This reset link is invalid." - if token doesn't exist

---

## How to Test & Debug

### Step 1: Check Error Logs
Password reset now logs every step to PHP error logs.

**On XAMPP Windows:**
```
c:\xampp\apache\logs\error.log
```

**Look for entries like:**
```
Reset attempt - Token received: a1b2c3d... (length: 64)
Reset token hash generated. Looking up in database...
Reset token validated successfully for user: user@email.com
```

### Step 2: Manual Testing

#### Test Case 1: Valid Reset
1. Go to `forgot_password.php`
2. Enter a valid email
3. Check your email for reset link
4. Click the link
5. If it works, you should see the reset form
6. If it fails, check the error log

#### Test Case 2: Expired Token
1. Generate a reset token
2. Wait 30+ minutes
3. Click the reset link
4. Should show: "This reset link has expired"

#### Test Case 3: Invalid Token
1. Manually craft a URL with wrong token:
   `reset_password.php?token=invalid123`
2. Should show: "Invalid reset token format"

### Step 3: Direct Database Check

Check if token was actually saved:
```sql
SELECT email, reset_token_hash, reset_token_expiry FROM users WHERE email='test@email.com';
```

You should see:
- `reset_token_hash`: SHA256 hash (64 chars)
- `reset_token_expiry`: DateTime in future

---

## Complete Flow Diagram

```
User enters email
    ↓
[forgot_password.php]
├─ Generate: token = bin2hex(random_bytes(32))  [64 hex chars]
├─ Hash: tokenHash = hash('sha256', $token)
├─ Set expiry: time() + 1800 [30 minutes from now]
├─ Store in DB: reset_token_hash = tokenHash, reset_token_expiry = datetime
├─ Build URL: app_base_url()/reset_password.php?token=PLAINTEXT_TOKEN
└─ Send email with link
    ↓
User clicks email link
    ↓
[reset_password.php]
├─ Get token from URL: ?token=PLAINTEXT_TOKEN
├─ Trim whitespace: trim($token)
├─ Validate format: preg_match(/^[a-f0-9]{64}$/i)
├─ Hash token again: hash('sha256', $token)
├─ Query DB: SELECT ... WHERE reset_token_hash = hash AND reset_token_expiry > NOW()
└─ If found → Show reset form
   If not found → Show error
    ↓
User enters new password
    ↓
[reset_password.php POST]
├─ Hash new password
├─ Update: password_hash = new_hash, reset_token_hash = NULL
└─ Redirect to login
```

---

## Common Issues & Solutions

| Issue | Cause | Solution |
|-------|-------|----------|
| "Invalid reset token format" | Token doesn't have 64 hex chars | Check error log for token length |
| "This reset link is invalid" | Token not in database | Token might not have been saved |
| "This reset link has expired" | 30 minutes passed | User must request new reset |
| Still shows "invalid" after fix | Browser cache | Clear browser cache & try again |
| Token works once but not twice | Works as designed | Each reset token can only be used once |

---

## Database Structure

**Required columns in `users` table:**
```sql
ALTER TABLE users ADD COLUMN reset_token_hash VARCHAR(255) DEFAULT NULL;
ALTER TABLE users ADD COLUMN reset_token_expiry DATETIME DEFAULT NULL;
```

These are already in your schema ✓

---

## Security Best Practices

✅ **What we do right:**
- Generate cryptographically secure random tokens (32 bytes = 256 bits)
- Hash tokens before storing (never store plaintext)
- Set short expiry (30 minutes)
- Invalidate token after use
- Validate token format strictly

✅ **Should also do:**
- Rate limit: Max 5 reset attempts per IP per hour
- Log all reset attempts for audit
- Notify user of password change via email
- Consider 2FA for sensitive accounts

---

## Monitoring

Monitor `c:\xampp\apache\logs\error.log` for patterns:

**Good patterns:**
- "Reset token validated successfully"
- "Password reset successful"

**Bad patterns:**
- "Invalid format" appearing many times = brute force attempt?
- "Token not found" appearing many times = attacker trying random tokens?
- "expired" appearing many times = users not clicking links in time?

---

## Quick Reference: Files Modified

1. **reset_password.php**
   - Added `trim()` to token
   - Added comprehensive logging
   - Changed `NOW()` to `UTC_TIMESTAMP()`
   - Better error messages with expiry detection

2. **forgot_password.php**
   - Added logging for token generation
   - Added logging for email sending

---

## Still Having Issues?

Check these in order:
1. ✓ Is email being sent? (Check inbox & spam)
2. ✓ Is token in database? (Run SQL check above)
3. ✓ Is token expired? (Check reset_token_expiry in DB)
4. ✓ Is token format 64 hex chars? (Check error log)
5. ✓ Is database timezone correct? (Check system timezone)
6. ✓ Is XAMPP MySQL running? (Check XAMPP Control Panel)

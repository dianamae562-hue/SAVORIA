<?php authStart($title, 'Your Savoria account', $intro, in_array($view, ['verified', 'updated'], true) ? 'check' : null); ?>
<?php if (in_array($view, ['verified', 'updated'], true)): ?><a class="button"
        href="account.php?view=login&amp;return=<?= h(rawurlencode($return)) ?>"><?= $view === 'verified' ? 'Continue to sign in' : 'Back to sign in' ?></a>
<?php elseif (in_array($view, ['verify-invalid', 'reset-invalid', 'unavailable'], true)): ?>
    <div class="auth-status-icon"><?= icon('mail') ?></div><a class="button"
        href="account.php?view=<?= $view === 'reset-invalid' ? 'forgot' : 'check' ?>&amp;return=<?= h(rawurlencode($return)) ?>">Request
        a new link</a>
<?php elseif ($view === 'check'): ?>
    <div class="auth-status-icon"><?= icon('mail') ?></div>
    <p class="hint">Open the verification link in your inbox. Check your spam folder if it does not arrive.</p>
    <form class="account-action" data-action="resend"
        data-cooldown="<?= max(0, (int) ($_SESSION['resend_until'] ?? 0) - time()) ?>"><input type="hidden" name="return"
            value="<?= h($return) ?>"><?php accountField('email', 'Email', 'email', $user['email'] ?? $_SESSION['pending_email'] ?? '', 'mail', 'Use the email for your account.'); ?>
        <p class="form-message" role="status" aria-live="polite"></p><button type="submit">Resend verification
            email</button>
        <p class="hint" data-cooldown-note aria-live="polite">You can request another link after one minute.</p>
    </form>
<?php else: ?>
    <form class="account-action" data-action="<?= $view ?>" novalidate><input type="hidden" name="return"
            value="<?= h($return) ?>">
        <?php if ($view === 'register'): ?>
            <div class="field-grid auth-name-fields">
                <?php accountField('firstname', 'First name', 'text', '', 'user', '', 80);
                accountField('lastname', 'Last name', 'text', '', 'user', '', 80); ?>
            </div>
            <div class="field-grid">
                <?php accountField('email', 'Email', 'email', '', 'mail', '', 120);
                accountField('phone', 'Mobile number', 'tel', '', 'phone', 'Use +63 or a number like 0917 123 4567.', 30); ?>
            </div>
            <div class="field-grid">
                <?php accountField('password', 'Password', 'password', '', 'lock', 'At least 10 characters.', 72);
                accountField('confirm_password', 'Confirm password', 'password', '', 'lock', '', 72); ?>
            </div>
            <ul class="password-rules hint" data-password-rules>
                <li data-rule="length">At least 10 characters</li>
                <li data-rule="match">Passwords match</li>
            </ul><label class="checkbox"><input type="checkbox" name="terms" required><span>I agree to the <button type="button"
                        class="inline-link" data-open-drawer="termsPrivacy">Terms and Privacy notice</button>.</span></label>
        <?php elseif ($view === 'login'): accountField('email', 'Email', 'email', '', 'mail');
            accountField('password', 'Password', 'password', '', 'lock'); ?>
            <div class="auth-recovery-link"><a href="account.php?view=forgot&amp;return=<?= h(rawurlencode($return)) ?>">Forgot your password?</a></div>
        <?php elseif ($view === 'forgot'): accountField('email', 'Email', 'email', '', 'mail');
        elseif ($view === 'reset'):
            accountField('password', 'New password', 'password', '', 'lock', 'At least 10 characters.', 72);
            accountField('confirm_password', 'Confirm new password', 'password', '', 'lock', '', 72); ?>
            <ul class="password-rules hint" data-password-rules>
                <li data-rule="length">At least 10 characters</li>
                <li data-rule="match">Passwords match</li>
            </ul>
        <?php endif; ?>
        <p class="form-message" role="status" aria-live="polite"></p><?php if ($view === 'forgot'): ?>
            <section class="auth-request-result" hidden role="status" aria-live="polite" tabindex="-1">
                <h2>Check your email</h2>
                <p>If an account exists for that email, a reset link will be sent. Please check your inbox and spam folder.</p>
            </section><?php endif; ?><button
            type="submit"><?= ['login' => 'Sign in', 'register' => 'Create account', 'forgot' => 'Send reset link', 'reset' => 'Reset password', 'verify' => 'Verify email address'][$view] ?></button><?php if ($view === 'forgot'): ?>
            <p class="hint" data-cooldown-note hidden></p><?php endif; ?>
    </form><?php endif; ?>
<?php if ($view === 'login'): ?>
    <p class="hint auth-switch">New here? <a
            href="account.php?view=register&amp;return=<?= h(rawurlencode($return)) ?>">Create an account</a></p>
<?php elseif ($view === 'register'): ?>
    <p class="hint auth-switch">Already have an account? <a
            href="account.php?view=login&amp;return=<?= h(rawurlencode($return)) ?>">Sign in</a></p>
<?php elseif (!in_array($view, ['verified', 'updated'], true)): ?><a class="text-link auth-switch"
        href="account.php?view=login&amp;return=<?= h(rawurlencode($return)) ?>">Back to sign in</a><?php endif; ?>
<?php authEnd(); ?>
<dialog class="drawer" id="termsPrivacy" aria-labelledby="termsTitle">
    <div class="drawer-header">
        <h2 id="termsTitle">Terms and Privacy notice</h2><button class="icon-button" data-close-drawer
            aria-label="Close notice"><?= icon('close') ?></button>
    </div>
    <div class="drawer-body">
        <h3>Reservations</h3>
        <p>Reservations need staff approval. Your table is held while staff review your request. The exact deadline is
            shown when you book.</p>
        <h3>Your details</h3>
        <p>Your name, email, and mobile number are used to manage your account and reservations. Important booking
            emails are always sent. Reminder emails can be turned off in your profile.</p>
        <p class="hint">The restaurant's full Terms and Privacy policy will be published here before launch.</p>
    </div>
</dialog>
<script src="assets/js/account.js" defer></script>
</body>

</html>
<?php
function accountField(string $name, string $label, string $type = 'text', string $value = '', string $symbol = 'mail', string $help = '', int $max = 120): void
{
    $id = 'account-' . $name; ?><label
        for="<?= $id ?>"><span id="<?= $id ?>-label"><?= $label ?></span><span class="field-with-icon"><?= icon($symbol) ?><input
                id="<?= $id ?>" aria-labelledby="<?= $id ?>-label" name="<?= $name ?>" type="<?= $type ?>" required
                <?= $name === 'email' && $GLOBALS['view'] === 'check' && AccountAuthService::pendingId() ? 'readonly' : '' ?>
                maxlength="<?= $max ?>" value="<?= h($value) ?>"
                <?= $type === 'password' && $GLOBALS['view'] !== 'login' ? 'minlength="10"' : '' ?>
                autocomplete="<?= in_array($name, ['password', 'confirm_password'], true) ? ($GLOBALS['view'] === 'login' ? 'current-password' : 'new-password') : match ($name) { 'firstname' => 'given-name', 'lastname' => 'family-name', 'phone' => 'tel', default => 'email'} ?>"
                <?= $help !== '' ? 'aria-describedby="' . $id . '-help"' : '' ?>><?php if ($type === 'password'): ?><button type="button"
                    class="password-toggle" data-password-target="<?= $id ?>" aria-controls="<?= $id ?>"
                    aria-label="Show <?= h(strtolower($label)) ?>"
                    aria-pressed="false"><?= icon('eye') ?></button><?php endif; ?></span><?php if ($help !== ''): ?><span
                id="<?= $id ?>-help" class="hint"><?= $help ?></span><?php endif; ?></label>
<?php }
?>
<?php
/**
 * Authentication endpoints: login, register, forgot (request reset), reset.
 * All POST + CSRF. Errors return to the form with old input and field errors.
 */
require dirname(__DIR__) . '/config/bootstrap.php';

require_post();
csrf_verify();

$data = request_data();
$action = (string) ($data['action'] ?? '');

$back = static function (string $page, AppException $e, array $keep = []) use ($data): never {
    remember_input(array_intersect_key($data, array_flip($keep)));
    $_SESSION['_errors'] = $e->errors();
    if (is_ajax()) {
        json_fail($e->getMessage(), $e->status(), ['errors' => $e->errors()]);
    }
    flash('error', $e->getMessage());
    redirect($page, isset($data['redirect']) && is_string($data['redirect']) && $data['redirect'] !== '' ? ['redirect' => $data['redirect']] : []);
};

switch ($action) {
    case 'login':
        try {
            $user = Auth::attempt(input_str($data, 'email', 190), is_string($data['password'] ?? null) ? $data['password'] : '', !empty($data['remember']));
        } catch (AppException $e) {
            $back('login.php', $e, ['email']);
        }
        $target = safe_redirect_target(is_string($data['redirect'] ?? null) ? $data['redirect'] : '', Auth::homeFor($user));
        if (in_array($target, ['login.php', 'register.php', 'logout.php'], true)) {
            $target = Auth::homeFor($user);
        }
        flash('success', 'Welcome back, ' . $user['first_name'] . '.');
        redirect($target);

    case 'register':
        try {
            $id = Auth::register($data);
        } catch (AppException $e) {
            $back('register.php', $e, ['first_name', 'last_name', 'email', 'phone']);
        }
        Auth::login($id);
        flash('success', 'Your account is ready. Welcome to Aurelia Grand.');
        $target = safe_redirect_target(is_string($data['redirect'] ?? null) ? $data['redirect'] : '', 'my-bookings.php');
        redirect($target);

    case 'forgot':
        try {
            Auth::requestPasswordReset(input_str($data, 'email', 190));
        } catch (AppException $e) {
            $back('forgot-password.php', $e, ['email']);
        }
        flash('success', 'If an account exists for that email, a reset link is on its way. It expires in ' . (int) app_config('security', 'reset_token_minutes') . ' minutes.');
        redirect('login.php');

    case 'reset':
        $token = input_str($data, 'token', 64);
        try {
            Auth::resetPassword(
                $token,
                is_string($data['password'] ?? null) ? $data['password'] : '',
                is_string($data['password_confirm'] ?? null) ? $data['password_confirm'] : ''
            );
        } catch (AppException $e) {
            $_SESSION['_errors'] = $e->errors();
            flash('error', $e->getMessage());
            redirect('reset-password.php', ['token' => $token]);
        }
        flash('success', 'Your password has been changed. Please sign in.');
        redirect('login.php');

    default:
        abort(404, 'Unknown action.');
}

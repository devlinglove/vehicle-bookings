<?php

namespace Framework\Middleware;

use Framework\Session;
use Framework\TripDb;

class Authorize
{
  /**
   * Log out sessions whose user/admin no longer exists in the database
   * (deleted account, wiped table, ...). Runs once per request from index.php,
   * so a stale session never shows the dashboard or passes the admin check.
   */
  public static function dropStaleLogins(): void
  {
    $checks = [
      'user'  => 'SELECT 1 FROM users  WHERE user_id = ?',
      'admin' => 'SELECT 1 FROM admins WHERE id = ?',
    ];

    if (!Session::has('user') && !Session::has('admin')) {
      return;
    }

    try {
      $pdo = (new TripDb())->getConn();

      foreach ($checks as $key => $sql) {
        $id = Session::get($key)['userId'] ?? null;
        if (!Session::has($key)) continue;

        $stmt = $pdo->prepare($sql);
        $stmt->execute([(int) $id]);

        if (!$id || !$stmt->fetchColumn()) {
          Session::clear($key);
          session_regenerate_id(true);
        }
      }
    } catch (\Throwable $e) {
      // DB unreachable: keep the session rather than logging everyone out
      error_log('[auth] could not verify session: ' . $e->getMessage());
    }
  }

  public function isAuthenticated()
  {
    return Session::has('user');
  }

  public function isAdminAuthenticated()
  {
    return Session::has('admin');
  }

  public function handle(string $role)
    {
        switch ($role) {

            case 'guest':
                if ($this->isAuthenticated()) {
                    return redirect('/');
                }
                break;

            case 'auth':
                if (!$this->isAuthenticated()) {
                    $this->rememberIntendedUrl();
                    return redirect('/auth/login');
                }
                break;

            // Any logged-in account: customer or admin
            case 'member':
                if (!$this->isAuthenticated() && !$this->isAdminAuthenticated()) {
                    $this->rememberIntendedUrl();
                    return redirect('/auth/login');
                }
                break;

            case 'admin':
                if (!$this->isAdminAuthenticated()) {
                    $this->rememberIntendedUrl();
                    return redirect('/admin/login');
                }
                break;
        }

        return null;
    }

    /**
     * Remember the page a guest tried to open (GET only), so login can send them back.
     */
    private function rememberIntendedUrl(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            Session::set('intended_url', $_SERVER['REQUEST_URI'] ?? '/');
        }
    }

    /**
     * Where to go after a successful login: the remembered page, or $default.
     * Only same-site paths are accepted.
     */
    public static function intendedUrl(string $default = '/'): string
    {
        $url = Session::get('intended_url');
        Session::clear('intended_url');

        return (is_string($url) && str_starts_with($url, '/') && !str_starts_with($url, '//')) ? $url : $default;
    }
  
}
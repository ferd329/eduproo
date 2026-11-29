<?php
// ============================================================
// USERS – base de datos en archivo JSON
// ============================================================
require_once __DIR__ . '/config.php';

class Users {

    private string $file;

    public function __construct() {
        // Asegurar que el directorio data/ exista
        if (!is_dir(DATA_DIR)) {
            if (!mkdir(DATA_DIR, 0750, true)) {
                throw new \RuntimeException('No se pudo crear: ' . DATA_DIR);
            }
        }
        $this->file = DATA_DIR . 'users.json';

        // Crear archivo con admin por defecto si no existe
        if (!file_exists($this->file)) {
            if (!filter_var(ADMIN_EMAIL, FILTER_VALIDATE_EMAIL) || strlen(ADMIN_PASSWORD) < 12) {
                throw new \RuntimeException('Configura un ADMIN_EMAIL válido y un ADMIN_PASSWORD de al menos 12 caracteres.');
            }
            $admin = [[
                'id'         => 1,
                'name'       => ADMIN_NAME,
                'email'      => ADMIN_EMAIL,
                'password'   => password_hash(ADMIN_PASSWORD, PASSWORD_BCRYPT),
                'role'       => 'admin',
                'status'     => 'activo',
                'registered' => date('Y-m-d'),
                'token'      => null,
                'token_exp'  => null,
            ]];
            file_put_contents($this->file, json_encode($admin, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
    }

    private function all(): array {
        $raw = file_get_contents($this->file);
        return $raw ? (json_decode($raw, true) ?: []) : [];
    }

    private function save(array $users): void {
        file_put_contents($this->file, json_encode(array_values($users), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public function findByEmail(string $email): ?array {
        foreach ($this->all() as $u) {
            if (strtolower($u['email']) === strtolower(trim($email))) return $u;
        }
        return null;
    }

    public function findById(int $id): ?array {
        foreach ($this->all() as $u) {
            if ((int)$u['id'] === $id) return $u;
        }
        return null;
    }

    public function create(string $name, string $email, string $plainPwd, string $role = 'estudiante'): array|false {
        if ($this->findByEmail($email)) return false;
        $users = $this->all();
        if ($role === 'estudiante') {
            foreach ($users as $u) {
                if (($u['role'] ?? '') === 'estudiante') return false;
            }
        }
        $newId = count($users) ? (int)max(array_column($users, 'id')) + 1 : 1;
        $user  = [
            'id'         => $newId,
            'name'       => $name,
            'email'      => $email,
            'password'   => password_hash($plainPwd, PASSWORD_BCRYPT),
            'role'       => $role,
            'status'     => 'activo',
            'registered' => date('Y-m-d'),
            'token'      => null,
            'token_exp'  => null,
        ];
        $users[] = $user;
        $this->save($users);
        return $user;
    }

    public function verify(string $email, string $plainPwd): ?array {
        $user = $this->findByEmail($email);
        if (!$user) return null;
        if ($user['status'] !== 'activo') return null;
        if (!password_verify($plainPwd, $user['password'])) return null;
        return $user;
    }

    public function setResetToken(string $email): ?string {
        $users = $this->all();
        foreach ($users as &$u) {
            if (strtolower($u['email']) === strtolower($email)) {
                $token        = bin2hex(random_bytes(32));
                $u['token']   = $token;
                $u['token_exp'] = time() + 3600;
                $this->save($users);
                return $token;
            }
        }
        return null;
    }

    public function resetPassword(string $email, string $token, string $newPwd): bool {
        $users = $this->all();
        foreach ($users as &$u) {
            if (strtolower($u['email']) === strtolower($email)
                && $u['token'] === $token
                && (int)$u['token_exp'] > time()
            ) {
                $u['password']  = password_hash($newPwd, PASSWORD_BCRYPT);
                $u['token']     = null;
                $u['token_exp'] = null;
                $this->save($users);
                return true;
            }
        }
        return false;
    }

    public function getAll(): array {
        return array_map(function($u) {
            unset($u['password'], $u['token'], $u['token_exp']);
            return $u;
        }, $this->all());
    }

    public function updateUser(int $id, array $fields): ?array {
        $users = $this->all();
        foreach ($users as &$u) {
            if ((int)$u['id'] === $id) {
                if (isset($fields['name'])) $u['name'] = trim((string)$fields['name']);
                if (isset($fields['email'])) $u['email'] = trim((string)$fields['email']);
                if (isset($fields['role'])) $u['role'] = trim((string)$fields['role']);
                if (isset($fields['status'])) $u['status'] = trim((string)$fields['status']);
                if (isset($fields['avatarColor'])) $u['avatarColor'] = trim((string)$fields['avatarColor']);
                if (!empty($fields['password'])) {
                    $u['password'] = password_hash((string)$fields['password'], PASSWORD_BCRYPT);
                }
                $this->save($users);
                unset($u['password'], $u['token'], $u['token_exp']);
                return $u;
            }
        }
        return null;
    }
}

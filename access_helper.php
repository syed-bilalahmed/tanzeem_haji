<?php
// Note: PHP 7.x polyfills (str_starts_with, str_ends_with, str_contains) are defined in config.php
// and do not need to be repeated here. config.php is always loaded before access_helper.php.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Check if the logged-in user has a specific role or belongs to one of the given roles
 * @param string|array $role Single role string or array of allowed roles
 * @return bool
 */
if (!function_exists('has_role')) {
    function has_role($role) {
        if (!isset($_SESSION['user_id']) || empty($_SESSION['role'])) {
            return false;
        }

        $current_role = strtolower(trim((string)$_SESSION['role']));

        if (is_array($role)) {
            $allowed_roles = array_map(function($r) { return strtolower(trim((string)$r)); }, $role);
            return in_array($current_role, $allowed_roles, true);
        }

        return $current_role === strtolower(trim((string)$role));
    }
}

/**
 * Check if current user is Admin
 * @return bool
 */
if (!function_exists('is_admin')) {
    function is_admin() {
        return has_role('admin');
    }
}

/**
 * Get current session user role
 * @return string
 */
if (!function_exists('get_user_role')) {
    function get_user_role() {
        return $_SESSION['role'] ?? 'guest';
    }
}

/**
 * Enforce role-based page access control.
 * Terminates script execution with a formatted Access Denied message if check fails.
 * @param string|array $roles Allowed role or list of allowed roles
 * @return void
 */
if (!function_exists('require_role')) {
    function require_role($roles) {
        if (!has_role($roles)) {
            $role_str = is_array($roles) ? implode(', ', $roles) : $roles;
            die("
                <div style='max-width: 600px; margin: 60px auto; text-align: center; font-family: Arial, sans-serif; direction: rtl;'>
                    <div style='background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; padding: 25px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1);'>
                        <h3 style='margin-top: 0; font-weight: bold;'>رسائی ممانعت (Access Denied)</h3>
                        <p style='font-size: 16px; margin: 15px 0;'>آپ کے پاس اس صفحے کو دیکھنے کا اختیار نہیں ہے۔ اس صفحے کے لیے <strong>[{$role_str}]</strong> رول درکار ہے۔</p>
                        <p style='font-size: 14px; color: #666;'>You do not have required role permissions to view this page.</p>
                        <a href='dashboard.php' style='display: inline-block; margin-top: 15px; background: #004d40; color: #fff; padding: 10px 20px; border-radius: 6px; text-decoration: none; font-weight: bold;'>ڈیش بورڈ پر واپس جائیں</a>
                    </div>
                </div>
            ");
        }
    }
}

/**
 * Check if the logged-in user has a specific permission
 * @param string $permission
 * @return bool
 */
if (!function_exists('has_permission')) {
    function has_permission($permission) {
        $permission = trim((string)$permission);

        // Dashboard is accessible to any logged in user
        if ($permission === 'dashboard' && isset($_SESSION['user_id'])) {
            return true;
        }

        // Admin role has all permissions
        if (is_admin()) {
            return true;
        }
        
        // Manager role has view permissions for all modules
        if (has_role('manager') && !str_ends_with($permission, '_edit')) {
            return true;
        }

        // Accountant role has full edit/view permissions for financial modules
        if (has_role('accountant')) {
            $acct_modules = ['ledger', 'ledger_edit', 'collections', 'collections_edit', 'salaries', 'salaries_edit', 'reports', 'rents', 'rents_edit'];
            if (in_array($permission, $acct_modules, true)) {
                return true;
            }
        }
        
        // Check specific user permissions string
        if (isset($_SESSION['permissions'])) {
            $user_perms = array_filter(array_map('trim', explode(',', (string)$_SESSION['permissions'])));
            
            // If checking for explicit edit permission (e.g. 'collections_edit')
            if (str_ends_with($permission, '_edit')) {
                return in_array($permission, $user_perms, true);
            }
            
            // If checking for view permission (e.g. 'collections')
            // Then having EITHER 'collections' OR 'collections_edit' Grants View Access.
            if (in_array($permission, $user_perms, true) || in_array($permission . '_edit', $user_perms, true)) {
                return true;
            }
        }
        
        return false;
    }
}

/**
 * Enforce permission-based page access control.
 * @param string $permission Required permission key
 * @return void
 */
if (!function_exists('require_permission')) {
    function require_permission($permission) {
        if (!has_permission($permission)) {
            die("
                <div style='max-width: 600px; margin: 60px auto; text-align: center; font-family: Arial, sans-serif; direction: rtl;'>
                    <div style='background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; padding: 25px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1);'>
                        <h3 style='margin-top: 0; font-weight: bold;'>رسائی ممانعت (Access Denied)</h3>
                        <p style='font-size: 16px; margin: 15px 0;'>آپ کے پاس اس ماڈیول (<strong>{$permission}</strong>) کو دیکھنے کا اختیار نہیں ہے۔</p>
                        <p style='font-size: 14px; color: #666;'>You do not have required permissions to perform this operation.</p>
                        <a href='dashboard.php' style='display: inline-block; margin-top: 15px; background: #004d40; color: #fff; padding: 10px 20px; border-radius: 6px; text-decoration: none; font-weight: bold;'>ڈیش بورڈ پر واپس جائیں</a>
                    </div>
                </div>
            ");
        }
    }
}

/**
 * Get all available roles in the system
 * @return array
 */
if (!function_exists('get_all_roles')) {
    function get_all_roles() {
        return [
            'admin'      => ['label' => 'ایڈمن (Administrator)', 'desc' => 'تمام اختیارات اور مینجمنٹ حاصل ہے'],
            'manager'    => ['label' => 'مینجر (Manager)', 'desc' => 'تمام ماڈیولز دیکھنے کے اختیارات حاصل ہیں'],
            'accountant' => ['label' => 'اکاؤنٹنٹ (Accountant)', 'desc' => 'کھاتہ، چندہ اور مالیاتی ماڈیولز کے مکمل اختیارات'],
            'user'       => ['label' => 'عام یوزر (Standard User)', 'desc' => 'مخصوص گرانٹ شدہ اختیارات کے مطابق رسائی']
        ];
    }
}

/**
 * Get all available modules for permission settings
 * @return array
 */
if (!function_exists('get_all_modules')) {
    function get_all_modules() {
        return [
            'dashboard'   => ['label' => 'ڈیش بورڈ (Dashboard)', 'has_edit' => false],
            'collections' => ['label' => 'چندہ (Collections)', 'has_edit' => true],
            'ledger'      => ['label' => 'کھاتہ (Monthly Ledger)', 'has_edit' => true],
            'salaries'    => ['label' => 'تنخواہ (Salaries)', 'has_edit' => true],
            'notices'     => ['label' => 'نوٹیفکیشن (Notices)', 'has_edit' => true],
            'reports'     => ['label' => 'رپورٹس (Reports)', 'has_edit' => false],
            'rents'       => ['label' => 'دکانوں کا کرایہ (Shop Rents)', 'has_edit' => true],
            'funeral'     => ['label' => 'تجہیز و تکفین (Funeral)', 'has_edit' => true],
        ];
    }
}

/**
 * Format user permission badges cleanly for both desktop tables and mobile cards.
 * @param array $user_row Database row from users table
 * @param array $modules Modules map from get_all_modules()
 * @return array List of HTML pill/badge strings
 */
if (!function_exists('format_user_permission_badges')) {
    function format_user_permission_badges($user_row, $modules) {
        $role = strtolower($user_row['role'] ?? 'user');
        if ($role === 'admin') {
            return ['<span class="mobile-perm-pill bg-danger bg-opacity-10 text-danger border border-danger-subtle"><i class="fas fa-crown"></i> تمام اختیارات (Full Access)</span>'];
        }
        $perms = array_filter(array_map('trim', explode(',', (string)($user_row['permissions'] ?? ''))));
        $badges = [];
        foreach ($perms as $p) {
            $is_edit = str_ends_with($p, '_edit');
            $base_module = $is_edit ? substr($p, 0, -5) : $p;
            $label_prefix = $is_edit ? 'مکمل (Edit): ' : 'صرف دیکھیں (View): ';
            $pill_class = $is_edit
                ? 'bg-success bg-opacity-10 text-success border border-success-subtle'
                : 'bg-info bg-opacity-10 text-dark border border-info-subtle';
            $mod_label = isset($modules[$base_module]) ? $modules[$base_module]['label'] : htmlspecialchars($p);
            $badges[] = "<span class='mobile-perm-pill {$pill_class}'>{$label_prefix}{$mod_label}</span>";
        }
        return $badges;
    }
}

/**
 * Render mobile-friendly module permission cards shared across add_user.php and edit_user.php.
 * @param array $modules Modules map from get_all_modules()
 * @param array $selected_map Associative array module_key => 'none'|'view'|'edit'
 * @return void
 */
if (!function_exists('render_module_permission_cards')) {
    function render_module_permission_cards($modules, $selected_map = []) {
        echo '<div class="row g-2 g-md-3">';
        foreach ($modules as $key => $module) {
            $val = $selected_map[$key] ?? 'none';
            $safe_key = htmlspecialchars($key, ENT_QUOTES, 'UTF-8');
            $safe_label = htmlspecialchars($module['label'], ENT_QUOTES, 'UTF-8');
            echo '<div class="col-12 col-sm-6 col-lg-4">';
            echo '  <div class="perm-module-card" data-module-card="' . $safe_key . '">';
            echo '    <div class="fw-bold text-dark d-flex align-items-center gap-2"><i class="fas fa-layer-group text-success"></i><span>' . $safe_label . '</span></div>';
            echo '    <div class="perm-radio-group">';
            echo '      <div>';
            echo '        <input class="perm-radio" type="radio" name="permissions[' . $safe_key . ']" value="none" id="perm_' . $safe_key . '_none" data-module="' . $safe_key . '" ' . ($val === 'none' ? 'checked' : '') . '>';
            echo '        <label for="perm_' . $safe_key . '_none">کوئی نہیں<br><small class="opacity-75">None</small></label>';
            echo '      </div>';
            echo '      <div>';
            echo '        <input class="perm-radio" type="radio" name="permissions[' . $safe_key . ']" value="view" id="perm_' . $safe_key . '_view" data-module="' . $safe_key . '" ' . ($val === 'view' ? 'checked' : '') . '>';
            echo '        <label for="perm_' . $safe_key . '_view">دیکھیں<br><small class="opacity-75">View</small></label>';
            echo '      </div>';
            if (!empty($module['has_edit'])) {
                echo '      <div>';
                echo '        <input class="perm-radio" type="radio" name="permissions[' . $safe_key . ']" value="edit" id="perm_' . $safe_key . '_edit" data-module="' . $safe_key . '" ' . ($val === 'edit' ? 'checked' : '') . '>';
                echo '        <label for="perm_' . $safe_key . '_edit">مکمل<br><small class="opacity-75">Edit</small></label>';
                echo '      </div>';
            } else {
                echo '      <div class="d-flex align-items-center justify-content-center text-muted small border rounded bg-light" style="font-size:0.75rem;">صرف ویو</div>';
            }
            echo '    </div>';
            echo '  </div>';
            echo '</div>';
        }
        echo '</div>';
    }
}
?>

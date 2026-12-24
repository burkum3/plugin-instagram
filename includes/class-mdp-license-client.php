<?php
/**
 * Cliente de MDP Licencias. Se copia tal cual en cada plugin.
 *
 * Envía al panel una vez al día el dominio, la versión del plugin y una clave aleatoria de esta web.
 * Si el panel no responde, se mantiene el último estado recibido.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('MDP_License_Client')) {
    class MDP_License_Client
    {
        const WARN_DAYS = 30;

        private $panel;
        private $file;
        private $slug;
        private $option;

        public function __construct($panel, $file, $slug)
        {
            $this->panel = untrailingslashit($panel);
            $this->file = $file;
            $this->slug = $slug;
            $this->option = 'mdp_license_' . $slug;

            $hook = 'mdp_license_check_' . $slug;
            add_action($hook, array($this, 'check'));
            add_action('init', function () use ($hook) {
                if (!wp_next_scheduled($hook)) {
                    wp_schedule_event(time(), 'daily', $hook);
                }
            });
            register_deactivation_hook($file, function () use ($hook) {
                wp_clear_scheduled_hook($hook);
            });
            add_action('admin_init', array($this, 'recheck_if_blocked'));
            add_action('admin_notices', array($this, 'notice'));
            // Solo actúa en plugins con la cabecera "Update URI" apuntando al panel
            add_filter('update_plugins_' . wp_parse_url($panel, PHP_URL_HOST), array($this, 'update'), 10, 3);
        }

        private function state()
        {
            return wp_parse_args(get_option($this->option, array()), array(
                'key' => '',
                'status' => 'active',
                'expires' => '',
                'checked' => 0,
            ));
        }

        public function is_active()
        {
            $state = $this->state();
            return 'revoked' !== $state['status'] && ('' === $state['expires'] || wp_date('Y-m-d') <= $state['expires']);
        }

        /**
         * Consulta el panel. Devuelve la respuesta, o null si no hay una válida
         */
        public function check()
        {
            $state = $this->state();
            if ('' === $state['key']) {
                $state['key'] = wp_generate_password(40, false);
            }
            $state['checked'] = time();
            update_option($this->option, $state);

            $header = get_file_data($this->file, array('version' => 'Version'));
            // ?rest_route= funciona con cualquier configuración de enlaces permanentes
            $response = wp_remote_post($this->panel . '/?rest_route=/mdp-licencias/v1/check', array(
                'timeout' => 10,
                'body' => array(
                    'slug' => $this->slug,
                    'url' => home_url(),
                    'version' => $header['version'],
                    'key' => $state['key'],
                ),
            ));
            if (200 !== wp_remote_retrieve_response_code($response)) {
                return null;
            }
            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (!is_array($data) || !in_array($data['status'] ?? '', array('active', 'revoked'), true)
                || !preg_match('/^(\d{4}-\d\d-\d\d)?$/D', $data['expires'] ?? '-')) {
                return null;
            }
            $state['status'] = $data['status'];
            $state['expires'] = $data['expires'];
            update_option($this->option, $state);
            return $data;
        }

        /**
         * Para que una reactivación no tarde un día en notarse
         */
        public function recheck_if_blocked()
        {
            if (!wp_doing_ajax() && !$this->is_active() && $this->state()['checked'] < time() - HOUR_IN_SECONDS) {
                $this->check();
            }
        }

        public function update($update, $plugin_data, $plugin_file)
        {
            if (plugin_basename($this->file) !== $plugin_file) {
                return $update;
            }
            $data = $this->check();
            return empty($data['update']) ? $update : array_merge($data['update'], array('slug' => $this->slug, 'url' => $this->panel));
        }

        public function notice()
        {
            if (!current_user_can('manage_options')) {
                return;
            }
            $state = $this->state();
            $active = $this->is_active();
            if ($active && ('' === $state['expires'] || $state['expires'] > wp_date('Y-m-d', time() + self::WARN_DAYS * DAY_IN_SECONDS))) {
                return;
            }
            $date = '' === $state['expires'] ? '' : implode('/', array_reverse(explode('-', $state['expires'])));
            if ($active) {
                $text = "la licencia termina el $date. Después de ese día dejará de funcionar.";
            } elseif ('revoked' === $state['status']) {
                $text = 'la licencia de esta web se ha revocado y el plugin ya no funciona.';
            } else {
                $text = "la licencia terminó el $date y el plugin ya no funciona.";
            }
            $header = get_file_data($this->file, array('name' => 'Plugin Name'));
            printf(
                '<div class="notice notice-%s"><p><strong>%s:</strong> %s Contacta con MDP Marketing Digital Pymes.</p></div>',
                $active ? 'warning' : 'error',
                esc_html($header['name']),
                esc_html($text)
            );
        }
    }
}

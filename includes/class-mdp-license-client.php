<?php
/**
 * Cliente de MDP Licencias. Se copia tal cual en cada plugin.
 *
 * El plugin solo funciona si esta web está aprobada en el panel.
 * Envía al panel cada hora el dominio, la versión del plugin y una clave aleatoria de esta web.
 * Si el panel no responde, se mantiene el último estado recibido.
 * El panel también avisa a la web de cada cambio, firmado con esa clave, para que se aplique al momento.
 */

if (!defined('ABSPATH')) {
    exit;
}

// Varios plugins de la misma web comparten la primera copia que se carga. Si cambia este código, cambiar el nombre
// de la clase (MDP_License_Client_3...) aquí y en cada plugin que lo actualice, para que no use una copia antigua
if (!class_exists('MDP_License_Client_2')) {
    class MDP_License_Client_2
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
            add_action($hook, array($this, 'check_if_due'));
            add_action('init', function () use ($hook) {
                if (!wp_next_scheduled($hook)) {
                    wp_schedule_event(time(), 'hourly', $hook);
                }
            });
            register_deactivation_hook($file, function () use ($hook) {
                wp_clear_scheduled_hook($hook);
            });
            add_action('admin_init', array($this, 'check_if_due'));
            add_action('rest_api_init', array($this, 'register_route'));
            add_action('admin_notices', array($this, 'notice'));
            add_action('admin_post_mdp_license_check_' . $slug, array($this, 'check_now'));
            // Solo actúa en plugins con la cabecera "Update URI" apuntando al panel
            add_filter('update_plugins_' . wp_parse_url($panel, PHP_URL_HOST), array($this, 'update'), 10, 3);
        }

        private function state()
        {
            return wp_parse_args(get_option($this->option, array()), array(
                'key' => '',
                'status' => 'pending',
                'expires' => '',
                'checked' => 0,
                'shown' => false,
                'error' => '',
            ));
        }

        public function is_active()
        {
            $state = $this->state();
            return 'active' === $state['status'] && ('' === $state['expires'] || wp_date('Y-m-d') <= $state['expires']);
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
            if (is_wp_error($response)) {
                return $this->failed($response->get_error_message());
            }
            $code = wp_remote_retrieve_response_code($response);
            if (200 !== $code) {
                // El principio de la página ayuda a saber si responde el panel o un cortafuegos
                $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(wp_remote_retrieve_body($response))));
                return $this->failed("respuesta $code. " . wp_html_excerpt($text, 150, '…'));
            }
            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (!is_array($data) || !in_array($data['status'] ?? '', array('active', 'pending', 'revoked'), true)
                || !preg_match('/^(\d{4}-\d\d-\d\d)?$/D', $data['expires'] ?? '-')) {
                return $this->failed('la respuesta no es válida.');
            }
            $this->apply($data['status'], $data['expires']);
            return $data;
        }

        /**
         * Guarda por qué falló la consulta; el estado de la licencia no cambia
         */
        private function failed($error)
        {
            $error = str_ireplace(wp_parse_url($this->panel, PHP_URL_HOST), 'servidor de licencias', $error);
            update_option($this->option, array_merge($this->state(), array('error' => $error)));
            return null;
        }

        /**
         * Botón "Comprobar ahora" del aviso
         */
        public function check_now()
        {
            check_admin_referer('mdp_license_check_' . $this->slug);
            if (!current_user_can('manage_options')) {
                wp_die('No tienes permiso.', '', array('response' => 403));
            }
            $this->check();
            wp_safe_redirect(wp_get_referer() ?: admin_url());
            exit;
        }

        private function apply($status, $expires)
        {
            update_option($this->option, array_merge($this->state(), array('status' => $status, 'expires' => $expires, 'error' => '')));
            $this->purge_if_changed();
        }

        public function register_route()
        {
            // Pública: la llama el panel sin usuario. La firma se comprueba en push()
            register_rest_route('mdp-license/v1', '/push/' . $this->slug, array(
                'methods' => 'POST',
                'callback' => array($this, 'push'),
                'permission_callback' => '__return_true',
                'args' => array(
                    'status' => array('type' => 'string', 'required' => true, 'enum' => array('active', 'pending', 'revoked')),
                    'expires' => array('type' => 'string', 'required' => true, 'pattern' => '^([0-9]{4}-[0-9]{2}-[0-9]{2})?$'),
                    'time' => array('type' => 'integer', 'required' => true),
                    'sig' => array('type' => 'string', 'required' => true),
                ),
            ));
        }

        /**
         * Cambio enviado por el panel
         */
        public function push($request)
        {
            $key = $this->state()['key'];
            $sig = hash_hmac('sha256', implode('|', array($this->slug, $request['status'], $request['expires'], $request['time'])), hash('sha256', $key));
            if ('' === $key || !hash_equals($sig, $request['sig']) || abs(time() - $request['time']) > 5 * MINUTE_IN_SECONDS) {
                return new WP_Error('forbidden', 'Firma no válida.', array('status' => 403));
            }
            $this->apply($request['status'], $request['expires']);
            return array('applied' => true);
        }

        /**
         * Las páginas en caché seguirían mostrando (u ocultando) el plugin
         */
        private function purge_if_changed()
        {
            $state = $this->state();
            $active = $this->is_active();
            if ($active === $state['shown']) {
                return;
            }
            $state['shown'] = $active;
            update_option($this->option, $state);

            do_action('litespeed_purge_all');
            do_action('cache_enabler_clear_complete_cache');
            do_action('breeze_clear_all_cache');
            foreach (array('rocket_clean_domain', 'w3tc_flush_all', 'wp_cache_clear_cache', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache') as $purge) {
                if (function_exists($purge)) {
                    $purge();
                }
            }
        }

        /**
         * Respaldo por si no llega un aviso del panel
         */
        public function check_if_due()
        {
            if (wp_doing_ajax()) {
                return;
            }
            if ($this->state()['checked'] <= time() - HOUR_IN_SECONDS + MINUTE_IN_SECONDS) {
                $this->check();
            }
            // La caducidad llega por fecha, sin aviso del panel
            $this->purge_if_changed();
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
            } elseif ('pending' === $state['status']) {
                $text = 'esta web todavía no está autorizada y el plugin no funciona. Se comprueba cada hora.';
            } else {
                $text = "la licencia terminó el $date y el plugin ya no funciona.";
            }
            if ('' !== $state['error']) {
                $text .= ' No se ha podido conectar con el servidor de licencias: ' . rtrim($state['error'], '. ') . '.';
            }
            $header = get_file_data($this->file, array('name' => 'Plugin Name'));
            $action = 'mdp_license_check_' . $this->slug;
            printf(
                '<div class="notice notice-%s"><p><strong>%s:</strong> %s Contacta con MDP Marketing Digital Pymes. <a href="%s">Comprobar ahora</a></p></div>',
                $active ? 'warning' : 'error',
                esc_html($header['name']),
                esc_html($text),
                esc_url(wp_nonce_url(admin_url('admin-post.php?action=' . $action), $action))
            );
        }
    }
}

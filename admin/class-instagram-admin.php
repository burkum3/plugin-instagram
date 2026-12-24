<?php
/**
 * Clase para el panel de administración
 */

if (!defined('ABSPATH')) {
    exit;
}

class Instagram_Feed_Admin
{

    /**
     * Instancia única
     */
    private static $instance = null;

    /**
     * Obtener instancia única
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct()
    {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_styles'));
        add_action('wp_ajax_instagram_feed_test_connection', array($this, 'test_connection'));
        add_action('wp_ajax_instagram_feed_preview', array($this, 'render_preview'));
        add_action('admin_notices', array($this, 'token_notice'));
    }

    /**
     * Ajustes de diseño: nombre (sin prefijo) => array(valor por defecto, función de saneado).
     * Los usan el registro, el guardado y la vista previa.
     */
    private function design_fields()
    {
        return array(
            'style' => array('classic', array($this, 'sanitize_style')),
            'display_mode' => array('grid', array($this, 'sanitize_display_mode')),
            'limit' => array(9, array($this, 'sanitize_limit')),
            'show_header' => array(true, 'rest_sanitize_boolean'),
            'hover_effect' => array(true, 'rest_sanitize_boolean'),
            'show_more_button' => array(true, 'rest_sanitize_boolean'),
            'text_color' => array('#333333', 'sanitize_hex_color'),
            'overlay_color' => array('#000000', 'sanitize_hex_color'),
            'overlay_opacity' => array(0.8, array($this, 'sanitize_opacity')),
            'border_radius' => array(8, array($this, 'sanitize_radius')),
            'header_bg' => array('#f5f5f5', 'sanitize_hex_color'),
            'header_border' => array('#dddddd', 'sanitize_hex_color'),
            'header_padding' => array(20, array($this, 'sanitize_padding')),
        );
    }

    /**
     * Sanear un valor de diseño; si no es válido, el valor por defecto
     */
    private function sanitize_field($name, $raw)
    {
        list($default, $callback) = $this->design_fields()[$name];
        $value = call_user_func($callback, is_string($raw) ? wp_unslash($raw) : $raw);
        return (null === $value || '' === $value) ? $default : $value;
    }

    /**
     * Añadir menú de administración
     */
    public function add_admin_menu()
    {
        add_menu_page(
            'Instagram Feed',
            'Instagram Feed',
            'manage_options',
            'instagram-feed',
            array($this, 'render_admin_page'),
            'dashicons-instagram',
            30
        );
    }

    /**
     * Registrar configuraciones
     */
    public function register_settings()
    {
        register_setting(
            'instagram_feed_settings',
            'instagram_feed_token',
            array(
                'type' => 'string',
                'sanitize_callback' => array('Instagram_Feed_Helpers', 'sanitize_token'),
                'default' => ''
            )
        );

        foreach ($this->design_fields() as $name => $field) {
            register_setting('instagram_feed_settings', 'instagram_feed_' . $name, array(
                'sanitize_callback' => $field[1],
                'default' => $field[0],
            ));
        }
    }

    /**
     * Sanitizar modo de visualización
     */
    public function sanitize_display_mode($value)
    {
        $allowed = array('grid', 'carousel');
        return in_array($value, $allowed, true) ? $value : 'grid';
    }

    /**
     * Sanitizar estilo visual
     */
    public function sanitize_style($value)
    {
        return in_array($value, array('classic', 'modern'), true) ? $value : 'classic';
    }

    /**
     * Sanitizar opacidad (0-1)
     */
    public function sanitize_opacity($value)
    {
        $value = floatval($value);
        return max(0, min(1, $value));
    }

    /**
     * Número de posts (1 - máximo que se cachea)
     */
    public function sanitize_limit($value)
    {
        return max(1, min(Instagram_Feed_API::MAX_POSTS, absint($value)));
    }

    /**
     * Redondeo de esquinas (0-50 px)
     */
    public function sanitize_radius($value)
    {
        return min(50, absint($value));
    }

    /**
     * Padding de cabecera (0-100 px)
     */
    public function sanitize_padding($value)
    {
        return min(100, absint($value));
    }

    /**
     * Cargar estilos y script del panel
     */
    public function enqueue_styles($hook)
    {
        if ('toplevel_page_instagram-feed' !== $hook) {
            return;
        }

        wp_enqueue_style(
            'instagram-feed-admin',
            INSTAGRAM_FEED_PLUGIN_URL . 'admin/css/instagram-admin.css',
            array(),
            INSTAGRAM_FEED_VERSION
        );

        wp_enqueue_script(
            'instagram-feed-admin',
            INSTAGRAM_FEED_PLUGIN_URL . 'admin/js/instagram-admin.js',
            array(),
            INSTAGRAM_FEED_VERSION,
            true
        );
    }

    /**
     * Guardar el formulario
     */
    private function save_settings()
    {
        check_admin_referer('instagram_feed_settings');

        // Campo vacío = mantener el token actual (el panel ya no lo muestra)
        $token = isset($_POST['instagram_feed_token']) ? Instagram_Feed_Helpers::sanitize_token(wp_unslash($_POST['instagram_feed_token'])) : '';
        if ('' !== $token) {
            update_option('instagram_feed_token', $token);
        }

        foreach ($this->design_fields() as $name => $field) {
            $key = 'instagram_feed_' . $name;
            if (is_bool($field[0])) { // casilla: si no viene en el POST, está desmarcada
                $value = isset($_POST[$key]);
            } else {
                $value = $this->sanitize_field($name, isset($_POST[$key]) ? $_POST[$key] : $field[0]);
            }
            update_option($key, $value);
        }

        Instagram_Feed_API::clear_cache();
    }

    /**
     * Valor guardado de un ajuste de diseño
     */
    private function get_field($name)
    {
        return get_option('instagram_feed_' . $name, $this->design_fields()[$name][0]);
    }

    /**
     * Tarjeta de estado de la conexión
     */
    private function render_status($token)
    {
        $error = get_option('instagram_feed_token_error', '');
        $profile = null;

        if ('' === $token) {
            $state = 'off';
            $title = 'Sin conectar';
            $lines = array('Pega el token de la cuenta de Instagram en la pestaña Conexión.');
        } elseif ('' !== $error) {
            $state = 'error';
            $title = 'El token no funciona';
            $lines = array($error);
        } else {
            $profile = (new Instagram_Feed_API($token))->get_profile_info();
            if (is_wp_error($profile)) {
                $state = 'error';
                $title = 'No se pudo conectar con Instagram';
                $lines = array($profile->get_error_message());
                $profile = null;
            } else {
                $state = 'ok';
                $title = 'Conectado como @' . $profile['username'];
                $lines = array();
            }
        }

        if ('' !== $token) {
            $date_format = get_option('date_format');
            $expires = (int) get_option('instagram_feed_token_expires', 0);
            $refreshed = (int) get_option('instagram_feed_token_refreshed', 0);
            $last_check = (int) get_option('instagram_feed_last_check', 0);

            $renewal = array();
            if ('error' !== $state) {
                $renewal[] = $expires
                    ? sprintf('Token renovado automáticamente el %s · caduca el %s', date_i18n($date_format, $refreshed ?: time()), date_i18n($date_format, $expires))
                    : 'La renovación automática empieza cuando el token tiene más de 24 h';
            }
            if ($last_check) {
                $renewal[] = sprintf('última comprobación hace %s', human_time_diff($last_check));
            }
            if ($renewal) {
                $lines[] = ucfirst(implode(' · ', $renewal));
            }
        }
        ?>
        <div class="igf-status igf-status-<?php echo esc_attr($state); ?>">
            <?php if ($profile && !empty($profile['profile_picture_url'])): ?>
                <img class="igf-status-pic" src="<?php echo esc_url($profile['profile_picture_url']); ?>" alt="" width="44" height="44" />
            <?php else: ?>
                <span class="igf-status-pic dashicons dashicons-instagram" aria-hidden="true"></span>
            <?php endif; ?>
            <div class="igf-status-text">
                <strong><?php echo esc_html($title); ?></strong>
                <?php foreach ($lines as $line): ?>
                    <span><?php echo esc_html($line); ?></span>
                <?php endforeach; ?>
            </div>
            <?php if ('' !== $token): ?>
                <button type="button" class="button" id="igf-test-connection"
                    data-nonce="<?php echo esc_attr(wp_create_nonce('instagram_feed_test_connection')); ?>">Probar conexión</button>
            <?php endif; ?>
        </div>
        <div id="igf-connection-result" aria-live="polite"></div>
        <?php
    }

    /**
     * Renderizar página de administración
     */
    public function render_admin_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (isset($_POST['instagram_feed_save'])) {
            $this->save_settings();
            echo '<div class="notice notice-success is-dismissible"><p>Cambios guardados.</p></div>';
        }

        $token = get_option('instagram_feed_token', '');
        $f = array();
        foreach (array_keys($this->design_fields()) as $name) {
            $f[$name] = $this->get_field($name);
        }
        $token_hint = strlen($token) > 12 ? substr($token, 0, 4) . '…' . substr($token, -4) : '';
        $preview_url = add_query_arg(array(
            'action' => 'instagram_feed_preview',
            'nonce' => wp_create_nonce('instagram_feed_preview'),
        ), admin_url('admin-ajax.php'));
        ?>
        <div class="wrap igf-admin">
            <h1>Instagram Feed</h1>

            <?php $this->render_status($token); ?>

            <form method="post" action="" id="igf-form">
                <?php wp_nonce_field('instagram_feed_settings'); ?>

                <nav class="igf-tabs" role="tablist" aria-label="Secciones de ajustes">
                    <button type="button" role="tab" id="igf-tab-conexion" aria-controls="igf-panel-conexion" aria-selected="false">Conexión</button>
                    <button type="button" role="tab" id="igf-tab-diseno" aria-controls="igf-panel-diseno" aria-selected="true">Diseño</button>
                    <button type="button" role="tab" id="igf-tab-uso" aria-controls="igf-panel-uso" aria-selected="false">Uso</button>
                </nav>

                <!-- Conexión -->
                <section class="igf-panel" role="tabpanel" id="igf-panel-conexion" aria-labelledby="igf-tab-conexion" hidden>
                    <div class="igf-columns">
                        <div>
                            <h2>Token de acceso</h2>
                            <?php if ('' !== $token): ?>
                                <p class="igf-token-current">
                                    Token guardado: <code><?php echo esc_html($token_hint); ?></code>
                                    <button type="button" class="button-link" id="igf-change-token" aria-expanded="false" aria-controls="igf-token-field">Cambiar token</button>
                                </p>
                            <?php endif; ?>
                            <p id="igf-token-field" <?php echo '' !== $token ? 'hidden' : ''; ?>>
                                <label for="instagram_feed_token" class="igf-label">Nuevo token</label>
                                <input type="password" id="instagram_feed_token" name="instagram_feed_token" class="large-text"
                                    autocomplete="off" spellcheck="false" placeholder="IGAA…" />
                                <span class="description">Pega el token que te envían los propietarios de la cuenta. Si lo dejas vacío, se mantiene el actual.</span>
                            </p>
                        </div>
                        <aside class="igf-help">
                            <h3>Cómo conseguir el token</h3>
                            <ol>
                                <li>En <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener noreferrer">Meta for Developers</a>, crea una app y añade el producto <strong>Instagram</strong>.</li>
                                <li>En la configuración de la API con inicio de sesión de Instagram, añade la cuenta y genera su token.</li>
                                <li>La cuenta debe ser profesional (empresa o creador).</li>
                                <li>Pega el token aquí. Empieza por <code>IG</code>.</li>
                            </ol>
                            <p>El plugin renueva el token solo cada día. Si deja de funcionar, verás un aviso en el escritorio y llegará un email a <?php echo esc_html(get_option('admin_email')); ?>.</p>
                        </aside>
                    </div>
                </section>

                <!-- Diseño -->
                <section class="igf-panel" role="tabpanel" id="igf-panel-diseno" aria-labelledby="igf-tab-diseno">
                    <div class="igf-columns">
                        <div class="igf-design">
                            <fieldset>
                                <legend class="igf-label">Estilo</legend>
                                <div class="igf-choices">
                                    <label class="igf-choice">
                                        <input type="radio" name="instagram_feed_style" value="classic" <?php checked($f['style'], 'classic'); ?> />
                                        <span class="igf-thumb igf-thumb-classic" aria-hidden="true"><i></i><b></b></span>
                                        <span class="igf-choice-name">Clásico</span>
                                        <span class="igf-choice-desc">Cabecera en caja con el usuario</span>
                                    </label>
                                    <label class="igf-choice">
                                        <input type="radio" name="instagram_feed_style" value="modern" <?php checked($f['style'], 'modern'); ?> />
                                        <span class="igf-thumb igf-thumb-modern" aria-hidden="true"><i></i><b></b></span>
                                        <span class="igf-choice-name">Moderno</span>
                                        <span class="igf-choice-desc">Foto, seguidores y botón Seguir</span>
                                    </label>
                                </div>
                            </fieldset>

                            <fieldset>
                                <legend class="igf-label">Modo</legend>
                                <div class="igf-choices">
                                    <label class="igf-choice">
                                        <input type="radio" name="instagram_feed_display_mode" value="grid" <?php checked($f['display_mode'], 'grid'); ?> />
                                        <span class="dashicons dashicons-grid-view" aria-hidden="true"></span>
                                        <span class="igf-choice-name">Cuadrícula</span>
                                    </label>
                                    <label class="igf-choice">
                                        <input type="radio" name="instagram_feed_display_mode" value="carousel" <?php checked($f['display_mode'], 'carousel'); ?> />
                                        <span class="dashicons dashicons-leftright" aria-hidden="true"></span>
                                        <span class="igf-choice-name">Carrusel</span>
                                    </label>
                                </div>
                            </fieldset>

                            <h3 class="igf-group">Publicaciones</h3>
                            <div class="igf-row">
                                <label for="instagram_feed_limit">Número de posts</label>
                                <input type="number" id="instagram_feed_limit" name="instagram_feed_limit" class="small-text"
                                    min="1" max="<?php echo esc_attr(Instagram_Feed_API::MAX_POSTS); ?>" value="<?php echo esc_attr($f['limit']); ?>" />
                            </div>
                            <div class="igf-row">
                                <label for="instagram_feed_show_header">Mostrar cabecera</label>
                                <input type="checkbox" class="igf-switch" id="instagram_feed_show_header" name="instagram_feed_show_header"
                                    value="1" <?php checked((bool) $f['show_header']); ?> />
                            </div>
                            <div class="igf-row">
                                <label for="instagram_feed_hover_effect">Efecto al pasar el ratón</label>
                                <input type="checkbox" class="igf-switch" id="instagram_feed_hover_effect" name="instagram_feed_hover_effect"
                                    value="1" <?php checked((bool) $f['hover_effect']); ?> />
                            </div>
                            <div class="igf-row igf-modern-only">
                                <label for="instagram_feed_show_more_button">Botón «Ver más en Instagram»</label>
                                <input type="checkbox" class="igf-switch" id="instagram_feed_show_more_button" name="instagram_feed_show_more_button"
                                    value="1" <?php checked((bool) $f['show_more_button']); ?> />
                            </div>

                            <h3 class="igf-group">Colores y forma</h3>
                            <div class="igf-row">
                                <label for="instagram_feed_text_color">Texto de la cabecera</label>
                                <input type="color" id="instagram_feed_text_color" name="instagram_feed_text_color" value="<?php echo esc_attr($f['text_color']); ?>" />
                            </div>
                            <div class="igf-row igf-hover-only">
                                <label for="instagram_feed_overlay_color">Capa al pasar el ratón</label>
                                <span class="igf-inline">
                                    <input type="color" id="instagram_feed_overlay_color" name="instagram_feed_overlay_color" value="<?php echo esc_attr($f['overlay_color']); ?>" />
                                    <input type="range" id="instagram_feed_overlay_opacity" name="instagram_feed_overlay_opacity" min="0" max="1" step="0.05"
                                        value="<?php echo esc_attr($f['overlay_opacity']); ?>" aria-label="Opacidad de la capa" />
                                    <output for="instagram_feed_overlay_opacity" data-suffix=" %" data-percent="1"></output>
                                </span>
                            </div>
                            <div class="igf-row">
                                <label for="instagram_feed_border_radius">Redondeo de esquinas</label>
                                <span class="igf-inline">
                                    <input type="range" id="instagram_feed_border_radius" name="instagram_feed_border_radius" min="0" max="50" step="1" value="<?php echo esc_attr($f['border_radius']); ?>" />
                                    <output for="instagram_feed_border_radius" data-suffix=" px"></output>
                                </span>
                            </div>

                            <div class="igf-classic-only">
                                <h3 class="igf-group">Cabecera (estilo clásico)</h3>
                                <div class="igf-row">
                                    <label for="instagram_feed_header_bg">Fondo</label>
                                    <input type="color" id="instagram_feed_header_bg" name="instagram_feed_header_bg" value="<?php echo esc_attr($f['header_bg']); ?>" />
                                </div>
                                <div class="igf-row">
                                    <label for="instagram_feed_header_border">Borde</label>
                                    <input type="color" id="instagram_feed_header_border" name="instagram_feed_header_border" value="<?php echo esc_attr($f['header_border']); ?>" />
                                </div>
                                <div class="igf-row">
                                    <label for="instagram_feed_header_padding">Espacio interior</label>
                                    <span class="igf-inline">
                                        <input type="range" id="instagram_feed_header_padding" name="instagram_feed_header_padding" min="0" max="100" step="1" value="<?php echo esc_attr($f['header_padding']); ?>" />
                                        <output for="instagram_feed_header_padding" data-suffix=" px"></output>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="igf-preview">
                            <div class="igf-preview-head">
                                <span class="igf-label">Vista previa</span>
                                <span class="description">Cambia al momento; guarda para aplicarlo en la web.</span>
                            </div>
                            <iframe id="igf-preview-frame" title="Vista previa del feed" data-src="<?php echo esc_url($preview_url); ?>"></iframe>
                        </div>
                    </div>
                </section>

                <!-- Uso -->
                <section class="igf-panel" role="tabpanel" id="igf-panel-uso" aria-labelledby="igf-tab-uso" hidden>
                    <h2>Mostrar el feed</h2>
                    <p>Pega este shortcode en cualquier página o entrada. En Elementor, usa el widget <strong>Shortcode</strong>.</p>
                    <div class="igf-shortcode">
                        <code id="igf-shortcode">[instagram_feed]</code>
                        <button type="button" class="button" data-copy="igf-shortcode">Copiar</button>
                    </div>
                    <p>Para mostrar otro número de posts en un sitio concreto:</p>
                    <div class="igf-shortcode">
                        <code id="igf-shortcode-limit">[instagram_feed limit="6"]</code>
                        <button type="button" class="button" data-copy="igf-shortcode-limit">Copiar</button>
                    </div>
                    <h3>Información</h3>
                    <ul class="igf-info">
                        <li>Versión <?php echo esc_html(INSTAGRAM_FEED_VERSION); ?></li>
                        <li>Las publicaciones se actualizan cada 2 horas y el perfil cada 6 horas. Al guardar cambios se actualizan al momento.</li>
                        <li>Máximo <?php echo esc_html(Instagram_Feed_API::MAX_POSTS); ?> posts por feed.</li>
                        <?php if (INSTAGRAM_FEED_LICENSE_URL) : ?>
                            <li>El feed solo se muestra si MDP ha autorizado esta web. La licencia se comprueba cada hora. Se envían a MDP el dominio de esta web, la versión del plugin y una clave aleatoria. No se envían el token ni datos de los visitantes. MDP puede fijar una fecha de fin o revocar la licencia.</li>
                            <li>La licencia cubre el uso y las actualizaciones del plugin. La conexión entre Instagram y la web depende de un token de acceso que gestiona Meta y que esta puede revocar en cualquier momento, por causas ajenas a la licencia y a nuestro servicio. Si esto ocurre, el feed dejará de actualizarse hasta que se vuelva a conectar la cuenta.</li>
                        <?php endif; ?>
                    </ul>
                </section>

                <p class="submit igf-submit">
                    <input type="submit" name="instagram_feed_save" class="button button-primary" value="Guardar cambios" />
                </p>
            </form>
        </div>
        <?php
    }

    /**
     * Vista previa del feed (iframe) con los ajustes del formulario sin guardar
     */
    public function render_preview()
    {
        check_ajax_referer('instagram_feed_preview', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_die('', '', 403);
        }

        foreach ($this->design_fields() as $name => $field) {
            if (!isset($_GET[$name])) {
                continue;
            }
            // 0 en vez de false: pre_option ignora false
            $value = is_bool($field[0]) ? (int) !empty($_GET[$name]) : $this->sanitize_field($name, $_GET[$name]);
            add_filter('pre_option_instagram_feed_' . $name, function () use ($value) {
                return $value;
            });
        }

        $limit = $this->get_field('limit');
        ?>
        <!doctype html>
        <html lang="es">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <link rel="stylesheet" href="<?php echo esc_url(INSTAGRAM_FEED_PLUGIN_URL . 'public/css/instagram-feed.css?ver=' . INSTAGRAM_FEED_VERSION); ?>">
            <style>
                body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #333; background: #fff; }
                .instagram-feed-container { margin: 0 auto; }
                a { color: inherit; }
            </style>
            <base target="_blank">
        </head>
        <body>
            <?php echo Instagram_Feed_Public::get_instance()->render_feed(array('limit' => $limit)); ?>
            <script src="<?php echo esc_url(INSTAGRAM_FEED_PLUGIN_URL . 'public/js/instagram-carousel.js?ver=' . INSTAGRAM_FEED_VERSION); ?>"></script>
        </body>
        </html>
        <?php
        exit;
    }

    /**
     * Aviso en todo el admin cuando el token no funciona o va a caducar
     */
    public function token_notice()
    {
        $error = get_option('instagram_feed_token_error', '');
        if ('' === $error || !current_user_can('manage_options')) {
            return;
        }

        printf(
            '<div class="notice notice-error"><p><strong>Instagram Feed:</strong> %s <a href="%s">Cambiar el token</a></p></div>',
            esc_html($error),
            esc_url(admin_url('admin.php?page=instagram-feed#conexion'))
        );
    }

    /**
     * Probar conexión con Instagram (sin caché)
     */
    public function test_connection()
    {
        check_ajax_referer('instagram_feed_test_connection', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'No tienes permiso.'), 403);
        }

        Instagram_Feed_API::clear_cache();
        $profile = (new Instagram_Feed_API())->get_profile_info();

        if (is_wp_error($profile)) {
            wp_send_json_error(array('message' => $profile->get_error_message()));
        }

        wp_send_json_success(array(
            'message' => sprintf(
                'Conexión correcta: @%s, cuenta %s, %s publicaciones.',
                $profile['username'],
                strtolower($profile['account_type'] ?? ''),
                number_format_i18n($profile['media_count'] ?? 0)
            ),
        ));
    }
}

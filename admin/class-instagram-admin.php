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
        add_action('admin_notices', array($this, 'token_notice'));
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

        register_setting(
            'instagram_feed_settings',
            'instagram_feed_border_radius',
            array(
                'type' => 'integer',
                'sanitize_callback' => 'absint',
                'default' => 8
            )
        );

        register_setting(
            'instagram_feed_settings',
            'instagram_feed_overlay_color',
            array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_hex_color',
                'default' => '#000000'
            )
        );

        register_setting(
            'instagram_feed_settings',
            'instagram_feed_overlay_opacity',
            array(
                'type' => 'number',
                'sanitize_callback' => array($this, 'sanitize_opacity'),
                'default' => 0.8
            )
        );

        register_setting(
            'instagram_feed_settings',
            'instagram_feed_header_bg',
            array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_hex_color',
                'default' => '#f5f5f5'
            )
        );

        register_setting(
            'instagram_feed_settings',
            'instagram_feed_header_border',
            array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_hex_color',
                'default' => '#dddddd'
            )
        );

        register_setting(
            'instagram_feed_settings',
            'instagram_feed_header_padding',
            array(
                'type' => 'integer',
                'sanitize_callback' => 'absint',
                'default' => 20
            )
        );

        register_setting(
            'instagram_feed_settings',
            'instagram_feed_text_color',
            array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_hex_color',
                'default' => '#333333'
            )
        );

        register_setting(
            'instagram_feed_settings',
            'instagram_feed_display_mode',
            array(
                'type' => 'string',
                'sanitize_callback' => array($this, 'sanitize_display_mode'),
                'default' => 'grid'
            )
        );
        
        register_setting(
            'instagram_feed_settings',
            'instagram_feed_show_header',
            array(
                'type' => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default' => true
            )
        );
    }

    /**
     * Sanitizar modo de visualización
     */
    public function sanitize_display_mode($value)
    {
        $allowed = array('grid', 'carousel');
        return in_array($value, $allowed) ? $value : 'grid';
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
     * Cargar estilos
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

        // Cargar jQuery para AJAX
        wp_enqueue_script('jquery');
    }

    /**
     * Renderizar página de administración
     */
    public function render_admin_page()
    {
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            return;
        }

        // Guardar configuración
        if (isset($_POST['instagram_feed_save'])) {
            check_admin_referer('instagram_feed_settings');

            $token = isset($_POST['instagram_feed_token']) ? $_POST['instagram_feed_token'] : '';
            $token = Instagram_Feed_Helpers::sanitize_token($token);
            update_option('instagram_feed_token', $token);

            $border_radius = isset($_POST['instagram_feed_border_radius']) ? absint($_POST['instagram_feed_border_radius']) : 8;
            update_option('instagram_feed_border_radius', $border_radius);

            $overlay_color = isset($_POST['instagram_feed_overlay_color']) ? sanitize_hex_color($_POST['instagram_feed_overlay_color']) : '#000000';
            update_option('instagram_feed_overlay_color', $overlay_color);

            $overlay_opacity = isset($_POST['instagram_feed_overlay_opacity']) ? floatval($_POST['instagram_feed_overlay_opacity']) : 0.8;
            $overlay_opacity = max(0, min(1, $overlay_opacity));
            update_option('instagram_feed_overlay_opacity', $overlay_opacity);

            $header_bg = isset($_POST['instagram_feed_header_bg']) ? sanitize_hex_color($_POST['instagram_feed_header_bg']) : '#f5f5f5';
            update_option('instagram_feed_header_bg', $header_bg);

            $header_border = isset($_POST['instagram_feed_header_border']) ? sanitize_hex_color($_POST['instagram_feed_header_border']) : '#dddddd';
            update_option('instagram_feed_header_border', $header_border);

            $header_padding = isset($_POST['instagram_feed_header_padding']) ? absint($_POST['instagram_feed_header_padding']) : 20;
            update_option('instagram_feed_header_padding', $header_padding);

            $text_color = isset($_POST['instagram_feed_text_color']) ? sanitize_hex_color($_POST['instagram_feed_text_color']) : '#333333';
            update_option('instagram_feed_text_color', $text_color);

            $display_mode = isset($_POST['instagram_feed_display_mode']) ? $_POST['instagram_feed_display_mode'] : 'grid';
            $display_mode = in_array($display_mode, array('grid', 'carousel')) ? $display_mode : 'grid';
            update_option('instagram_feed_display_mode', $display_mode);

            $show_header = isset($_POST['instagram_feed_show_header']) ? true : false;
            update_option('instagram_feed_show_header', $show_header);

            // Limpiar caché
            Instagram_Feed_API::clear_cache();

            echo '<div class="notice notice-success is-dismissible"><p>Configuración guardada correctamente.</p></div>';
        }

        $token = get_option('instagram_feed_token', '');
        $border_radius = get_option('instagram_feed_border_radius', 8);
        $overlay_color = get_option('instagram_feed_overlay_color', '#000000');
        $overlay_opacity = get_option('instagram_feed_overlay_opacity', 0.8);
        $header_bg = get_option('instagram_feed_header_bg', '#f5f5f5');
        $header_border = get_option('instagram_feed_header_border', '#dddddd');
        $header_padding = get_option('instagram_feed_header_padding', 20);
        $text_color = get_option('instagram_feed_text_color', '#333333');
        $display_mode = get_option('instagram_feed_display_mode', 'grid');
        $show_header = get_option('instagram_feed_show_header', true);

        ?>
        <div class="wrap instagram-feed-admin">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <div class="instagram-feed-container">
                <div class="instagram-feed-main">
                    <div class="card">
                        <h2>Configuración del Token de Instagram</h2>

                        <form method="post" action="">
                            <?php wp_nonce_field('instagram_feed_settings'); ?>

                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="instagram_feed_token">Token de Acceso</label>
                                    </th>
                                    <td>
                                        <input type="text" id="instagram_feed_token" name="instagram_feed_token"
                                            value="<?php echo esc_attr($token); ?>" class="regular-text"
                                            placeholder="Pega aquí tu token de Instagram" />
                                        <p class="description">
                                            Introduce tu token de acceso de Instagram Graph API.
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="instagram_feed_border_radius">Bordes Redondeados (px)</label>
                                    </th>
                                    <td>
                                        <input type="number" id="instagram_feed_border_radius"
                                            name="instagram_feed_border_radius" value="<?php echo esc_attr($border_radius); ?>"
                                            class="small-text" min="0" max="50" />
                                        <p class="description">
                                            Píxeles de redondeo para las esquinas de las imágenes (0-50).
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="instagram_feed_overlay_color">Color del Overlay</label>
                                    </th>
                                    <td>
                                        <input type="color" id="instagram_feed_overlay_color"
                                            name="instagram_feed_overlay_color"
                                            value="<?php echo esc_attr($overlay_color); ?>" />
                                        <p class="description">
                                            Color de la capa que aparece al pasar el ratón sobre las imágenes.
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="instagram_feed_overlay_opacity">Opacidad del Overlay</label>
                                    </th>
                                    <td>
                                        <input type="number" id="instagram_feed_overlay_opacity"
                                            name="instagram_feed_overlay_opacity"
                                            value="<?php echo esc_attr($overlay_opacity); ?>" class="small-text" min="0" max="1"
                                            step="0.1" />
                                        <p class="description">
                                            Opacidad del overlay (0 = transparente, 1 = opaco).
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="instagram_feed_header_bg">Color de Fondo de Cabecera</label>
                                    </th>
                                    <td>
                                        <input type="color" id="instagram_feed_header_bg" name="instagram_feed_header_bg"
                                            value="<?php echo esc_attr($header_bg); ?>" />
                                        <p class="description">
                                            Color de fondo de la cabecera del feed.
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="instagram_feed_header_border">Color del Borde de Cabecera</label>
                                    </th>
                                    <td>
                                        <input type="color" id="instagram_feed_header_border"
                                            name="instagram_feed_header_border"
                                            value="<?php echo esc_attr($header_border); ?>" />
                                        <p class="description">
                                            Color del borde de la cabecera.
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="instagram_feed_header_padding">Padding de Cabecera (px)</label>
                                    </th>
                                    <td>
                                        <input type="number" id="instagram_feed_header_padding"
                                            name="instagram_feed_header_padding"
                                            value="<?php echo esc_attr($header_padding); ?>" class="small-text" min="0"
                                            max="100" />
                                        <p class="description">
                                            Espacio interno de la cabecera en píxeles (0-100).
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="instagram_feed_text_color">Color del Texto</label>
                                    </th>
                                    <td>
                                        <input type="color" id="instagram_feed_text_color" name="instagram_feed_text_color"
                                            value="<?php echo esc_attr($text_color); ?>" />
                                        <p class="description">
                                            Color del nombre de usuario y handle en la cabecera.
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="instagram_feed_display_mode">Modo de Visualización</label>
                                    </th>
                                    <td>
                                        <select id="instagram_feed_display_mode" name="instagram_feed_display_mode">
                                            <option value="grid" <?php selected($display_mode, 'grid'); ?>>Cuadrícula (Grid)
                                            </option>
                                            <option value="carousel" <?php selected($display_mode, 'carousel'); ?>>Carrusel
                                            </option>
                                        </select>
                                        <p class="description">
                                            Elige cómo mostrar las imágenes: en cuadrícula o en carrusel con desplazamiento
                                            horizontal.
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="instagram_feed_show_header">Mostrar Cabecera</label>
                                    </th>
                                    <td>
                                        <label>
                                            <input type="checkbox" id="instagram_feed_show_header" name="instagram_feed_show_header"
                                                value="1" <?php checked($show_header, true); ?> />
                                            Mostrar nombre de usuario y cabecera del feed
                                        </label>
                                        <p class="description">
                                            Desactiva esta opción para ocultar la cabecera y mostrar solo las imágenes.
                                        </p>
                                    </td>
                                </tr>
                            </table>

                            <p class="submit">
                                <input type="submit" name="instagram_feed_save" class="button button-primary"
                                    value="Guardar Configuración" />

                                <?php if (!empty($token)): ?>
                                    <button type="button" id="test-connection-btn" class="button button-secondary">
                                        Probar Conexión
                                    </button>
                                <?php endif; ?>
                            </p>
                        </form>

                        <div id="connection-result"></div>
                    </div>

                    <div class="card">
                        <h2>Uso del Shortcode</h2>
                        <p>Para mostrar el feed de Instagram en tu sitio, usa el siguiente shortcode:</p>
                        <code class="shortcode-example">[instagram_feed]</code>
                        <p class="description">
                            Puedes insertar este shortcode en cualquier página, entrada o widget de texto.
                        </p>
                    </div>
                </div>

                <div class="instagram-feed-sidebar">
                    <div class="card">
                        <h3>📱 Cómo obtener tu Token</h3>
                        <ol>
                            <li>Ve a <a href="https://developers.facebook.com/" target="_blank">Facebook Developers</a></li>
                            <li>Crea una aplicación de Facebook</li>
                            <li>Añade el producto "Instagram Graph API"</li>
                            <li>Genera un token de acceso de usuario</li>
                            <li>Copia y pega el token aquí</li>
                        </ol>
                        <p class="description">
                            <strong>Nota:</strong> Los tokens tienen una duración de 60 días. Deberás renovarlo periódicamente.
                        </p>
                    </div>

                    <div class="card">
                        <h3>ℹ️ Información</h3>
                        <ul>
                            <li><strong>Versión:</strong> <?php echo INSTAGRAM_FEED_VERSION; ?></li>
                            <li><strong>Posts mostrados:</strong> 9 últimos</li>
                            <li><strong>Caché:</strong> 30 minutos</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <script>
            jQuery(document).ready(function ($) {
                $('#test-connection-btn').on('click', function (e) {
                    e.preventDefault();

                    var $btn = $(this);
                    var $result = $('#connection-result');

                    $btn.prop('disabled', true).text('Probando...');
                    $result.html('');

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'instagram_feed_test_connection',
                            nonce: '<?php echo wp_create_nonce('instagram_feed_test_connection'); ?>'
                        },
                        success: function (response) {
                            if (response.success) {
                                $result.html('<div class="notice notice-success"><p><strong>✓ Conexión exitosa!</strong><br>' + response.data.message + '</p></div>');
                            } else {
                                $result.html('<div class="notice notice-error"><p><strong>✗ Error de conexión</strong><br>' + response.data.message + '</p></div>');
                            }
                        },
                        error: function () {
                            $result.html('<div class="notice notice-error"><p>Error al probar la conexión.</p></div>');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).text('Probar Conexión');
                        }
                    });
                });
            });
        </script>
        <?php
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
            esc_url(admin_url('admin.php?page=instagram-feed'))
        );
    }

    /**
     * Probar conexión con Instagram
     */
    public function test_connection()
    {
        check_ajax_referer('instagram_feed_test_connection', 'nonce', false);

        $api = new Instagram_Feed_API();
        $profile = $api->get_profile_info();

        if (is_wp_error($profile)) {
            wp_send_json_error(array(
                'message' => $profile->get_error_message()
            ));
        }

        $message = sprintf(
            'Conectado como <strong>@%s</strong><br>Tipo de cuenta: %s<br>Total de posts: %d',
            esc_html($profile['username']),
            esc_html($profile['account_type']),
            intval($profile['media_count'])
        );

        wp_send_json_success(array(
            'message' => $message,
            'profile' => $profile
        ));
    }
}

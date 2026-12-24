<?php
/**
 * Clase para el frontend del plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class Instagram_Feed_Public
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
        add_shortcode('instagram_feed', array($this, 'render_feed'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_styles'));
    }

    /**
     * Cargar estilos
     */
    public function enqueue_styles()
    {
        wp_enqueue_style(
            'instagram-feed-public',
            INSTAGRAM_FEED_PLUGIN_URL . 'public/css/instagram-feed.css',
            array(),
            INSTAGRAM_FEED_VERSION
        );
    }

    /**
     * Renderizar feed de Instagram
     */
    public function render_feed($atts)
    {
        // Sin licencia no se muestra nada a los visitantes; el administrador ve el aviso en el escritorio
        if (!Instagram_Feed_Plugin::get_instance()->is_licensed()) {
            return '';
        }

        // Atributos del shortcode
        $atts = shortcode_atts(array(
            'limit' => get_option('instagram_feed_limit', 9),
        ), $atts);

        // Verificar si hay token configurado
        $token = get_option('instagram_feed_token');
        if (empty($token)) {
            return $this->render_error('No se ha configurado el token de Instagram. Por favor, configúralo en el panel de administración.');
        }

        // Obtener datos de Instagram
        $api = new Instagram_Feed_API($token);
        $profile = $api->get_profile_info();
        $posts = $api->get_recent_posts($atts['limit']);

        // Verificar errores
        if (is_wp_error($profile)) {
            return $this->render_error('Error al obtener información del perfil: ' . $profile->get_error_message());
        }

        if (is_wp_error($posts)) {
            return $this->render_error('Error al obtener posts: ' . $posts->get_error_message());
        }

        if (empty($posts)) {
            return $this->render_error('No se encontraron posts en esta cuenta de Instagram.');
        }

        // Arrastre del carrusel: solo se carga donde hay un carrusel
        if ('carousel' === get_option('instagram_feed_display_mode', 'grid')) {
            wp_enqueue_script('instagram-feed-carousel', INSTAGRAM_FEED_PLUGIN_URL . 'public/js/instagram-carousel.js', array(), INSTAGRAM_FEED_VERSION, true);
        }

        // Renderizar template
        ob_start();
        include INSTAGRAM_FEED_PLUGIN_DIR . 'public/templates/feed-template.php';
        return ob_get_clean();
    }

    /**
     * Renderizar mensaje de error
     */
    private function render_error($message)
    {
        return sprintf(
            '<div class="instagram-feed-error"><p>%s</p></div>',
            esc_html($message)
        );
    }
}

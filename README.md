# Instagram Feed Plugin para WordPress

Plugin de WordPress que muestra un feed de Instagram con los 9 últimos posts usando la API de Instagram Graph.

## 🚀 Características

- ✅ Muestra los 9 últimos posts de Instagram en un grid 3x3
- ✅ Cabecera con foto de perfil, nombre de usuario y estadísticas
- ✅ Enlaces directos a Instagram (se abren en nueva pestaña)
- ✅ Diseño moderno con gradientes y efectos hover
- ✅ Responsive (móvil, tablet, desktop)
- ✅ Caché automático para optimizar rendimiento
- ✅ Panel de administración para gestionar el token
- ✅ Soporte para fotos, videos y álbumes

## 📦 Instalación

1. Descarga o clona este repositorio
2. Copia la carpeta `plugin-instagram` a `/wp-content/plugins/`
3. Activa el plugin desde el panel de WordPress
4. Ve a "Instagram Feed" en el menú de administración
5. Configura tu token de Instagram

## 🔑 Cómo obtener el Token de Instagram

Para usar este plugin necesitas un token de acceso de Instagram Graph API:

1. Ve a [Facebook Developers](https://developers.facebook.com/)
2. Crea una aplicación de Facebook (o usa una existente)
3. Añade el producto "Instagram Graph API"
4. Conecta tu cuenta de Instagram Business o Creator
5. Genera un token de acceso de usuario
6. Copia el token y pégalo en el panel de administración del plugin

### Importante sobre el Token

- Los tokens de Instagram tienen una duración de **60 días**
- El plugin lo renueva solo cada día (WP-Cron), así que no caduca mientras la web tenga visitas
- Si el token deja de funcionar o va a caducar sin poder renovarse, aparece un aviso en el escritorio y se envía un email al administrador de la web
- Puedes usar el botón "Probar Conexión" para verificar que el token funciona correctamente

## 📝 Uso

Una vez configurado el token, puedes mostrar el feed de Instagram en cualquier página o entrada usando el shortcode:

```
[instagram_feed]
[instagram_feed limit="6"]
```

### Ejemplos de uso:

**En una página o entrada:**
Simplemente inserta el shortcode `[instagram_feed]` en el editor de WordPress.

**En un widget de texto:**
Añade un widget de texto y pega el shortcode.

**En tu tema (PHP):**
```php
<?php echo do_shortcode('[instagram_feed]'); ?>
```

## 🎨 Diseño

Dos estilos, a elegir en Instagram Feed > Diseño, y los dos en cuadrícula o carrusel:

- **Clásico:** cabecera en caja con el nombre de usuario; colores de fondo, borde y padding configurables.
- **Moderno:** cabecera con foto de perfil, publicaciones, seguidores y botón Seguir; texto del post al pasar el ratón y botón «Ver más en Instagram».

El carrusel se mueve solo y se puede arrastrar con el ratón o deslizar con el dedo; se detiene al pasar el ratón por encima.

En los dos se puede quitar el efecto al pasar el ratón, y en el Moderno el botón «Ver más en Instagram».

Los dos usan 3 columnas también en móvil y respetan la opción de «reducir movimiento» del sistema (el carrusel se detiene).

## ⚙️ Configuración

### Panel de Administración

La página "Instagram Feed" del menú de WordPress tiene:

- **Estado:** cuenta conectada, última renovación del token, caducidad y botón para probar la conexión.
- **Conexión:** cambiar el token (el guardado no se muestra completo).
- **Diseño:** estilo, modo, número de posts, cabecera, colores y redondeo, con vista previa en vivo.
- **Uso:** shortcodes para copiar.

### Caché

El plugin utiliza el sistema de transients de WordPress para cachear:

- **Información del perfil:** 6 horas
- **Posts:** 2 horas (se guardan los 24 últimos; cada feed muestra los que necesita)

Al guardar cambios en el panel se vacía la caché.

Si Instagram deja de responder o el token se revoca, se siguen mostrando las últimas publicaciones obtenidas y se reintenta cada 15 minutos. Las imágenes están en los servidores de Instagram y sus enlaces caducan, así que pueden dejar de cargar con los días.

Esto reduce las llamadas a la API y mejora el rendimiento.

## 🔐 Licencias

El feed solo se muestra en las webs autorizadas en el panel MDP Licencias (`INSTAGRAM_FEED_LICENSE_URL`). El plugin le envía cada hora el dominio, la versión y una clave aleatoria, y el panel avisa a la web de cada cambio para que se aplique al momento. Si la licencia falta, se revoca o caduca, el feed no se muestra y el administrador ve un aviso. Si el panel no responde, se mantiene el último estado. Las actualizaciones también llegan desde el panel.

## 🛠️ Estructura de Archivos

```
plugin-instagram/
├── instagram-feed-plugin.php    # Archivo principal
├── includes/
│   ├── class-instagram-api.php      # Manejo de API
│   └── class-instagram-helpers.php  # Funciones auxiliares
├── admin/
│   ├── class-instagram-admin.php    # Panel de administración
│   └── css/
│       └── instagram-admin.css      # Estilos del admin
├── public/
│   ├── class-instagram-public.php   # Frontend
│   ├── css/
│   │   └── instagram-feed.css       # Estilos del feed
│   └── templates/
│       └── feed-template.php        # Template HTML
└── README.md
```

## 🔧 Requisitos

- WordPress 5.0 o superior
- PHP 7.2 o superior
- Cuenta de Instagram Business o Creator
- Token de acceso de Instagram Graph API

## 📱 Endpoints de la API utilizados

El plugin utiliza los siguientes endpoints de Instagram Graph API:

- `/me?fields=id,username,account_type,media_count` - Información del perfil
- `/me/media?fields=id,caption,media_type,media_url,thumbnail_url,permalink,timestamp&limit=9` - Últimos posts

## 🐛 Solución de Problemas

### El feed no se muestra

1. Verifica que el token esté configurado correctamente
2. Usa el botón "Probar Conexión" en el panel de administración
3. Asegúrate de que tu cuenta de Instagram sea Business o Creator
4. Verifica que el token no haya expirado

### Error de API

- Revisa que el token sea válido
- Verifica que tu aplicación de Facebook tenga permisos de Instagram
- Comprueba que la cuenta de Instagram esté conectada a la aplicación

### El diseño no se ve bien

- Limpia la caché de WordPress
- Verifica que no haya conflictos con otros plugins de CSS
- Comprueba que los archivos CSS se estén cargando correctamente

## 📄 Licencia

GPL v2 or later

## 👨‍💻 Autor

Desarrollado con ❤️ para WordPress

## 🔄 Changelog

### Version 1.0.0
- Lanzamiento inicial
- Feed de Instagram con 9 posts
- Panel de administración
- Shortcode funcional
- Diseño responsive

<?php

return [
    'package_price' => ':credits créditos · :price',
    'topics' => [
        'getting-started' => ['title' => 'Primeros pasos', 'summary' => 'Crea tu cuenta y tu primera canción.'],
        'creating-songs' => ['title' => 'Creación de canciones', 'summary' => 'Letra, estilos musicales, voces y duración.'],
        'languages-and-pronunciation' => ['title' => 'Idiomas y pronunciación', 'summary' => 'Idiomas disponibles y experimentales, y consejos para que se entienda mejor la letra.'],
        'credits-and-payments' => ['title' => 'Créditos y pagos', 'summary' => 'Cuánto cuesta cada opción, cómo comprar créditos y cuándo se hacen reembolsos.'],
        'files-covers-and-reels' => ['title' => 'Archivos, portadas y reels', 'summary' => 'Descargas, portadas, reels y cuánto tiempo se guardan tus archivos.'],
        'account-and-privacy' => ['title' => 'Cuenta y privacidad', 'summary' => 'Inicio de sesión, canciones privadas, cómo compartir y cómo eliminar tu cuenta.'],
        'fixing-problems' => ['title' => 'Solución de problemas', 'summary' => 'Qué significan los mensajes de error y qué puedes hacer.'],
    ],
    'articles' => [
        'what-is-shrang' => ['title' => '¿Qué es Shrang?', 'body' => <<<'TEXT'
Shrang convierte tus palabras en canciones. Pega un poema o una letra, o describe una idea y deja que Shrang escriba la letra. Después, elige el idioma, el estilo musical y la voz. En 1–2 minutos tendrás una canción terminada con portada. También puedes crear reels cortos para compartir.

Shrang funciona en el teléfono y la computadora, en muchos idiomas.
TEXT],
        'create-your-first-song' => ['title' => 'Crea tu primera canción', 'body' => <<<'TEXT'
1. Crea una cuenta o inicia sesión y elige **Crear una canción**.
2. Elige el idioma de tu canción.
3. Pega tu letra o elige **Escribe la letra por mí** y describe tu idea.
4. Elige un estilo musical y una voz, o deja que Shrang decida.
5. Elige una duración disponible: 30 segundos, 60 segundos o 3 minutos.
6. Revisa tus opciones y elige **Crear una canción**.

Puedes cerrar la página mientras Shrang trabaja. Abre tu canción terminada desde **Mis clips**.
TEXT],
        'free-credits' => ['title' => 'Créditos gratis al crear una cuenta', 'body' => <<<'TEXT'
Las cuentas nuevas que cumplan los requisitos pueden recibir {{signup_bonus}} créditos gratis. Si Shrang te pide que confirmes tu correo electrónico, hazlo primero. Cada persona puede recibir créditos gratis una sola vez. Si ese correo ya los recibió o la red alcanzó su límite de créditos gratis, es posible que no te correspondan. No crees cuentas adicionales para recibir más. Los créditos gratis no tienen valor en efectivo.
TEXT],
        'writing-lyrics' => ['title' => 'Cómo escribir una letra fácil de cantar', 'body' => <<<'TEXT'
- Escribe una letra breve. Las canciones cortas suelen sonar con más claridad. Consulta la guía de palabras debajo del cuadro de texto.
- Escribe cada verso en una línea y deja una línea vacía entre estrofas. Estas pausas dan espacio para respirar al cantar.
- Escribe con la ortografía habitual. Los símbolos y las marcas decorativas de alargamiento se quitan automáticamente.
- Usa palabras que hayas escrito tú o que tengas permiso para usar.
TEXT],
        'write-for-me' => ['title' => 'Deja que Shrang escriba la letra', 'body' => <<<'TEXT'
En el paso de la letra, elige **Escribe la letra por mí**. Describe una idea, como «primavera en Jalalabad» o «una canción para la boda de mi hermano». Elige el botón que empieza con **Escribir la letra en**, seguido del idioma de tu canción. Shrang escribirá la letra en ese idioma. Puedes editarla antes de crear la canción. Esta función es gratis.
TEXT],
        'style-and-voice' => ['title' => 'Cómo elegir un estilo y una voz', 'body' => <<<'TEXT'
Cada idioma tiene sus propios estilos. Por ejemplo, ghazal o attan para pastún y pop o balada para inglés. **Deja que Shrang elija** selecciona un estilo que encaje con tu letra. También puedes describir el sonido, por ejemplo: «rubab suave, ritmo lento y emotivo».

Puedes dejar que Shrang elija la voz, o seleccionar una voz masculina, una femenina, un dúo o un coro.
TEXT],
        'song-lengths' => ['title' => 'Duración de las canciones: 30 segundos, 60 segundos o 3 minutos', 'body' => <<<'TEXT'
- 30 segundos: breve y clara, ideal para redes sociales. Caben unas {{words_30}} palabras.
- 60 segundos: una canción corta y completa. Caben unas {{words_60}} palabras.
- 3 minutos: una canción completa con estrofas y estribillo. Caben unas {{words_180}} palabras.

Si la letra es larga para la duración que elegiste, Shrang te avisa. Puedes crear la canción de todos modos, pero algunas palabras podrían cantarse deprisa u omitirse.
TEXT],
        'background-music' => ['title' => 'Música de fondo', 'body' => <<<'TEXT'
La música de fondo es música sin voz para narraciones, pódcasts, videos y redes sociales. En el primer paso de Crear, elige la opción de música de fondo. Describe el ambiente y crea tu música. Cuesta {{bed_music}} créditos.
TEXT],
        'song-languages' => ['title' => '¿En qué idiomas puedo crear canciones?', 'body' => <<<'TEXT'
Shrang puede cantar en pastún, darí, persa, urdu, árabe, hindi, inglés, español, francés, alemán, portugués, japonés y coreano. Elige el idioma en el primer paso de Crear. Algunos idiomas aparecen como experimentales. Lee el siguiente artículo para saber qué significa.
TEXT],
        'experimental-languages' => ['title' => '¿Qué significa «Experimental»?', 'body' => <<<'TEXT'
{{experimental_music_ai}} En otros idiomas, como pastún, darí, urdu y árabe, Shrang usa sus propias herramientas para ayudar con la pronunciación. Los resultados suelen ser muy buenos, aunque pueden variar más. Por eso, las canciones de 60 segundos y 3 minutos en esos idiomas llevan la etiqueta Experimental. Para que la letra se entienda mejor, elige 30 segundos.
TEXT],
        'pronunciation-tips' => ['title' => '¿Por qué se pronuncian mal algunas palabras?', 'body' => <<<'TEXT'
La voz que canta se crea con IA. A veces lee mal una palabra, sobre todo en idiomas experimentales y canciones largas. Prueba lo siguiente:

- Elige una duración menor.
- Usa la ortografía habitual.
- Escribe versos breves y deja una línea vacía entre estrofas.
- Inténtalo de nuevo. Cada canción sale diferente.

Mejoramos la pronunciación continuamente, palabra por palabra.
TEXT],
        'credit-costs' => ['title' => '¿Cuántos créditos cuesta cada opción?', 'body' => <<<'TEXT'
- Canción de 30 segundos: {{song_30}} créditos
- Canción de 60 segundos: {{song_60}} créditos
- Canción de 3 minutos: {{song_180}} créditos
- Todas las canciones incluyen una portada.
- Música de fondo: {{bed_music}} créditos
- Portada nueva para una canción: {{new_cover}} créditos
- Reel: {{reel_price}}, hasta {{reels_per_day}} reels al día
- **Escribe la letra por mí**: gratis

Shrang te muestra el precio antes de que confirmes.
TEXT],
        'buying-credits' => ['title' => 'Cómo comprar créditos', 'body' => <<<'TEXT'
Abre **Créditos** desde el menú y elige un paquete:

{{packages}}

Stripe procesa el pago de forma segura. Nunca vemos los datos de tu tarjeta. Los créditos se agregan justo después del pago y no vencen mientras tu cuenta siga activa. Sin suscripción.
TEXT],
        'song-failed-credits' => ['title' => 'No se pudo crear mi canción, ¿perdí mis créditos?', 'body' => <<<'TEXT'
Si falla una canción, portada o reel, los créditos vuelven a tu cuenta automáticamente. No tienes que contactarnos.

1. Abre la canción y lee el mensaje que aparece debajo.
2. Elige **Inténtalo de nuevo**. La mayoría de los problemas son temporales.
3. Si vuelve a fallar, abre el enlace **Cómo resolverlo** del mensaje.
TEXT],
        'finished-song-refunds' => ['title' => 'Por qué no se reembolsan los créditos de una canción terminada', 'body' => <<<'TEXT'
Cada canción se crea con IA y cada resultado es distinto. Cuando una canción se completa, el trabajo termina y se usan los créditos, aunque la pronunciación, la música o la voz no te gusten. Puedes probar una duración menor, otro estilo u otra voz, o volver a crear la canción.

Si te cobramos por error, escribe a support@shrang.com en un plazo de 14 días.
TEXT],
        'downloading-your-song' => ['title' => 'Cómo descargar tu canción', 'body' => ''],
        'file-retention' => ['title' => '¿Cuánto tiempo se guardan mis archivos?', 'body' => <<<'TEXT'
Shrang es una herramienta para crear, no un servicio de almacenamiento. Puedes descargar tus canciones, portadas y reels durante {{keep_days}} días desde que se crean. Te enviamos un correo electrónico {{reminder_days}} días antes de eliminar los archivos. En **Mis clips** ves hasta qué fecha está disponible cada elemento. Después, se eliminan los archivos y no se pueden recuperar. El título y la letra de tu canción se conservan en tu cuenta.
TEXT],
        'cover-art' => ['title' => 'Portadas', 'body' => <<<'TEXT'
Crear una canción incluye una portada. Si no se pudo crear la portada incluida, la canción sigue disponible. Ábrela en **Estudio** y elige **Nueva portada** para volver a intentar crear la portada incluida gratis. Si ya tienes una portada y quieres otra, **Nueva portada** cuesta {{new_cover}} créditos. Elige **Usar la nueva portada** o **Conservar la portada anterior**.
TEXT],
        'making-a-reel' => ['title' => 'Cómo crear un reel', 'body' => ''],
        'signing-in' => ['title' => 'Inicio de sesión y contraseñas', 'body' => <<<'TEXT'
Puedes iniciar sesión con tu correo electrónico y contraseña o con Google. Si no recuerdas tu contraseña, elige **¿Olvidaste tu contraseña?** en la página de inicio de sesión y sigue los pasos del correo. Si no ves nuestro mensaje, revisa tu carpeta de correo no deseado.
TEXT],
        'song-privacy' => ['title' => '¿Quién puede ver mis canciones?', 'body' => ''],
        'deleting-your-account' => ['title' => 'Cómo eliminar tu cuenta', 'body' => <<<'TEXT'
Abre **Cuenta** y elige **Eliminar mi cuenta**. Sigue los pasos de verificación que aparezcan y confirma. Tu cuenta y los archivos se eliminarán. Descarga primero lo que quieras conservar. No podrás revertir la eliminación.

Podemos conservar registros básicos, como los de pagos, cuando la ley lo exija. También guardamos registros codificados para evitar solicitudes repetidas de créditos gratis. Consulta la [Política de privacidad](/privacy) para más detalles.
TEXT],
        'your-data-and-privacy' => ['title' => 'Tus datos y tu privacidad', 'body' => <<<'TEXT'
No vendemos tus datos. Si quieres una copia, corregirlos o eliminarlos, escribe a support@shrang.com. Lee la [Política de privacidad](/privacy) completa para más detalles.
TEXT],
        'song-taking-a-long-time' => ['title' => 'La canción está tardando mucho', 'body' => <<<'TEXT'
Las canciones suelen tardar 1–2 minutos, las portadas 20–40 segundos y los reels 30–60 segundos. Si el servicio musical está ocupado, puede tardar más. Puedes cerrar la página. Shrang seguirá trabajando y tu canción aparecerá en **Mis clips**. Solo se usan créditos cuando la canción está lista.
TEXT],
        'lyrics-not-accepted' => ['title' => 'No se aceptó tu letra', 'body' => <<<'TEXT'
A veces, la IA musical rechaza letras que se parecen a canciones existentes o que contienen palabras que no admite. Te devolvemos tus créditos. Prueba a cambiar algunas líneas o quitar nombres de artistas reales o canciones, y vuelve a crear la canción.

Las canciones de 30 segundos quedan mejor con una letra breve. Si tienes una letra más larga, elige 60 segundos.
TEXT],
        'error-message' => ['title' => 'Veo un mensaje de error', 'body' => ''],
    ],
];

<?php

return [
    'package_price' => ':credits créditos · :price',
    'topics' => [
        'getting-started' => ['title' => 'Primeros pasos', 'summary' => 'Crea tu cuenta y tu primera canción.'],
        'creating-songs' => ['title' => 'Creación de canciones', 'summary' => 'Letra, estilos musicales, voces y duración.'],
        'languages-and-pronunciation' => ['title' => 'Idiomas y pronunciación', 'summary' => 'Idiomas disponibles y consejos para que se entienda mejor la letra.'],
        'credits-and-payments' => ['title' => 'Créditos y pagos', 'summary' => 'Cuánto cuesta cada opción, cómo comprar créditos y cuándo se hacen reembolsos.'],
        'files-covers-and-reels' => ['title' => 'Archivos, portadas y reels', 'summary' => 'Descargas, portadas, reels y cuánto tiempo se guardan tus archivos.'],
        'account-and-privacy' => ['title' => 'Cuenta y privacidad', 'summary' => 'Inicio de sesión, canciones privadas, cómo compartir y cómo eliminar tu cuenta.'],
        'fixing-problems' => ['title' => 'Solución de problemas', 'summary' => 'Qué significan los mensajes de error y qué puedes hacer.'],
    ],
    'articles' => [
        'what-is-shrang' => ['title' => '¿Qué es Shrang?', 'body' => <<<'TEXT'
Shrang convierte tus palabras en canciones. Elige primero el idioma. Usa tu poema o deja que Shrang escriba la letra a partir de tu idea. También puedes crear música sin voz.
TEXT],
        'create-your-first-song' => ['title' => 'Crea tu primera canción', 'body' => <<<'TEXT'
1. Abre **Crear una canción**. El idioma de la canción debe coincidir con el del poema.
2. Elige **Escribe la letra por mí**, **Ya tengo letra** o **Música de fondo**. La música de fondo no lleva voz.
3. Escribe una idea breve o pega el poema. Si al pulsar **Continuar** aparece una sugerencia, puedes cambiar de opción sin perder el texto o elegir **No, continuar así**.
4. Elige el estilo y la voz, y luego la duración.
5. Elige **Pública** o **Privada**. Las canciones públicas pueden aparecer en búsquedas. Solo tú puedes escuchar las privadas.
6. Revisa tus opciones y pulsa **Crear una canción**.
TEXT],
        'free-credits' => ['title' => 'Créditos gratis al crear una cuenta', 'body' => <<<'TEXT'
Tu primera canción completa es gratis. Las cuentas nuevas que cumplan los requisitos pueden recibir {{signup_bonus}} créditos gratis. Si Shrang te pide que confirmes tu correo electrónico, hazlo primero. Cada persona puede recibir créditos gratis una sola vez. Si ese correo ya los recibió o la red alcanzó su límite de créditos gratis, es posible que no te correspondan. No crees cuentas adicionales para recibir más. Los créditos gratis no tienen valor en efectivo.
TEXT],
        'writing-lyrics' => ['title' => 'Cómo escribir una letra fácil de cantar', 'body' => <<<'TEXT'
- Escribe una letra breve. Las canciones cortas suelen sonar con más claridad. Consulta la guía de palabras debajo del cuadro de texto.
- Escribe cada verso en una línea y deja una línea vacía entre estrofas. Estas pausas dan espacio para respirar al cantar.
- Escribe con la ortografía habitual. Los símbolos y las marcas decorativas de alargamiento se quitan automáticamente.
- Usa palabras que hayas escrito tú o que tengas permiso para usar.
TEXT],
        'write-for-me' => ['title' => 'Deja que Shrang escriba la letra', 'body' => <<<'TEXT'
Elige el idioma y luego **Escribe la letra por mí**. Cuenta para quién es la canción y qué quieres decir. Pulsa **Continuar**. Puedes editar la letra antes de crear la canción.
TEXT],
        'paste-your-poem' => ['title' => 'Escribe o pega tu poema o la letra de tu canción', 'body' => 'Elige **Ya tengo letra**. Escribe o pega solo las palabras que se cantarán, un verso por línea. Usa el alfabeto del idioma, por ejemplo, las letras pastunes en lugar de las latinas para el pastún. Revisa la ortografía y elimina notas e instrucciones.'],
        'birthday-song' => ['title' => 'Crea una canción de cumpleaños', 'body' => 'Elige **Escribe la letra por mí**. Indica la ocasión, el nombre y la relación, por ejemplo, «una canción de cumpleaños para mi hermana Sara». Para una boda u otra celebración, cambia la ocasión. Conserva la sugerencia si encaja. Revisa la letra y el nombre.'],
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
Elige **Música de fondo** en el menú o al crear una canción. Selecciona el uso y el ambiente, describe el sonido y crea la pista. No lleva voz y cuesta {{bed_music}} créditos.
TEXT],
        'song-languages' => ['title' => '¿En qué idiomas puedo crear canciones?', 'body' => <<<'TEXT'
Elige el idioma de tu poema. Si partes de una idea, elige el idioma en el que quieres que Shrang escriba y cante. Puedes cambiarlo encima del cuadro de texto sin perder lo escrito.
TEXT],
        'pronunciation-tips' => ['title' => '¿Por qué se pronuncian mal algunas palabras?', 'body' => <<<'TEXT'
La voz que canta se crea con IA. A veces lee mal una palabra. Prueba lo siguiente:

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

Stripe procesa el pago de forma segura. Nunca vemos los datos de tu tarjeta. Los créditos se agregan justo después del pago y no vencen mientras tu cuenta siga activa. Sin suscripción. Si has comprado créditos, guardamos tus canciones hasta que las elimines.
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
        'file-retention' => ['title' => '¿Cuánto tiempo se guardan mis archivos?', 'body' => 'Las canciones públicas permanecen en Shrang hasta que las elimines o las hagas privadas. Canciones privadas — Si has comprado créditos, guardamos tus canciones hasta que las elimines. En las cuentas gratuitas, eliminamos los archivos de la canción, la portada y el reel 90 días después de crear la canción o de hacerla privada, lo que ocurra más tarde. El título y la letra quedan en tu cuenta.'],
        'cover-art' => ['title' => 'Portadas', 'body' => <<<'TEXT'
Crear una canción incluye una portada. Si no se pudo crear la portada incluida, la canción sigue disponible. Ábrela en **Estudio** y elige **Nueva portada** para volver a intentar crear la portada incluida gratis. Si ya tienes una portada y quieres otra, **Nueva portada** cuesta {{new_cover}} créditos. Elige **Usar la nueva portada** o **Conservar la portada anterior**.
TEXT],
        'making-a-reel' => ['title' => 'Cómo crear un reel', 'body' => ''],
        'signing-in' => ['title' => 'Inicio de sesión y contraseñas', 'body' => <<<'TEXT'
Puedes iniciar sesión con tu correo electrónico y contraseña o con Google. Si no recuerdas tu contraseña, elige **¿Olvidaste tu contraseña?** en la página de inicio de sesión y sigue los pasos del correo. Si no ves nuestro mensaje, revisa tu carpeta de correo no deseado.
TEXT],
        'song-privacy' => ['title' => '¿Quién puede ver mis canciones?', 'body' => ''],
        'deleting-your-account' => ['title' => 'Cómo eliminar tu cuenta', 'body' => <<<'TEXT'
Si has comprado créditos, guardamos tus canciones hasta que las elimines. Al eliminar tu cuenta, se borran los archivos aunque no hayan pasado 90 días.

Abre **Cuenta** y elige **Eliminar mi cuenta**. Sigue los pasos de verificación que aparezcan y confirma. Tu cuenta y los archivos se eliminarán. Descarga primero lo que quieras conservar. No podrás revertir la eliminación.

Podemos conservar registros básicos, como los de pagos, cuando la ley lo exija. También guardamos registros codificados para evitar solicitudes repetidas de créditos gratis. Consulta la [Política de privacidad](/privacy) para más detalles.
TEXT],
        'your-data-and-privacy' => ['title' => 'Tus datos y tu privacidad', 'body' => <<<'TEXT'
No vendemos tus datos. Si quieres una copia, corregirlos o eliminarlos, escribe a support@shrang.com. Lee la [Política de privacidad](/privacy) completa para más detalles. Tú eliges quién puede escuchar.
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

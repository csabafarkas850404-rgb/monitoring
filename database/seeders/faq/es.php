<?php

/**
 * A GYIK induló tartalma spanyolul - a kulcsoknak pontosan meg kell egyezniük
 * a magyar mesterpéldányéval (database/seeders/faq/hu.php), lásd ott.
 */
return [
    'general' => [
        'title' => 'Información general',
        'items' => [
            'what-is-it' => [
                'question' => '¿Para qué sirve este sitio?',
                'answer' => 'Es una aplicación web que puedes usar después de crear una cuenta. Configura tu perfil, usa las funciones de tu plan y gestiona tu cuenta, tu suscripción y tus datos de facturación desde el menú de la cuenta.',
            ],
            'is-it-free' => [
                'question' => '¿Es gratis usarlo?',
                'answer' => 'Sí, el registro y las funciones básicas son gratuitos (plan Free). Si necesitas más, puedes elegir un plan de pago (Standard, Premium o Platinum) con límites más altos y funciones adicionales. Puedes ver los precios en tu moneda en la página de planes.',
            ],
            'minimum-age' => [
                'question' => '¿Qué edad hay que tener para usar el sitio?',
                'answer' => 'Solo pueden registrarse personas mayores de edad. La edad mínima es de :min_age años por defecto, pero en algunos países o estados es mayor (por ejemplo, 19 o 21 años); la comprobamos al registrarte según las normas del país elegido. Si te encuentras con un usuario que parece menor de edad, denúncialo con el motivo «Usuario menor de edad»: una denuncia así restringe la cuenta de inmediato hasta que la revisemos.',
            ],
            'devices' => [
                'question' => '¿En qué dispositivos y navegadores funciona?',
                'answer' => 'El sitio funciona en un navegador web en ordenadores, tabletas y móviles. Recomendamos una versión actualizada de un navegador moderno (Chrome, Firefox, Safari, Edge) con JavaScript y cookies activados. Las notificaciones push también necesitan el permiso de tu navegador: lo solicita la primera vez que las activas.',
            ],
            'language' => [
                'question' => '¿Cómo cambio el idioma?',
                'answer' => 'En tu primera visita usamos el idioma de tu navegador si es uno de los admitidos (húngaro, inglés, alemán, francés, español); si no, el sitio se muestra en húngaro. Puedes cambiarlo en cualquier momento con el selector de idioma del pie de la página (incluso sin iniciar sesión) o, con la sesión iniciada, en la sección <strong>«Apariencia e idioma»</strong> de la página <strong>«Mi cuenta»</strong>: la página cambia en cuanto eliges un idioma. Recordamos tu elección y también te enviamos los correos relacionados con tu cuenta en ese idioma.',
            ],
            'dark-mode' => [
                'question' => '¿Hay modo oscuro?',
                'answer' => 'Sí. En la página <strong>«Mi cuenta»</strong>, en la sección <strong>«Apariencia e idioma»</strong>, usa el botón <strong>«Alternar modo oscuro/claro»</strong>. El ajuste se guarda en ese navegador, así que tienes que elegirlo por separado en cada dispositivo. Por defecto se usa el modo claro.',
            ],
            'cookies' => [
                'question' => '¿Cómo cambio mi configuración de cookies?',
                'answer' => 'Puedes abrir la configuración en cualquier momento con el botón <strong>«Configuración de cookies»</strong> al pie de la página. Las cookies necesarias son imprescindibles para el funcionamiento del sitio y no se pueden desactivar; las cookies analíticas y de marketing puedes permitirlas o bloquearlas por separado, o aceptarlas o rechazarlas todas con un clic.',
            ],
            'session-expired' => [
                'question' => '¿Qué significa el mensaje «Tu sesión ha caducado»?',
                'answer' => 'Por seguridad, cada formulario tiene un token con validez limitada. Si una página ha estado abierta mucho tiempo (por ejemplo, porque el ordenador entró en suspensión), puede caducar. La página se recarga entonces: simplemente vuelve a enviar el formulario. Con un uso normal, el sitio lo mantiene actualizado automáticamente en segundo plano.',
            ],
            'logged-out' => [
                'question' => '¿Por qué se ha cerrado mi sesión?',
                'answer' => 'Si no marcaste <strong>«Recordarme»</strong>, tu sesión caduca tras :session_minutes minutos de inactividad y tienes que volver a iniciar sesión. Borrar las cookies del navegador o cerrar una ventana privada (de incógnito) también cierra la sesión. El acceso con Google o Facebook se recuerda automáticamente.',
            ],
            'where-to-get-help' => [
                'question' => '¿Dónde puedo pedir ayuda si no encuentro aquí la respuesta?',
                'answer' => 'Haz clic en el enlace <strong>«Reportar un problema»</strong> al pie de la página y elige a qué parte del sitio afecta tu problema. Primero te mostramos las preguntas frecuentes relacionadas, después (con la sesión iniciada, si está disponible) el asistente de IA y, por último, un formulario para escribirnos. Puedes seguir tus reportes y nuestras respuestas en la página <strong>«Mis comentarios/quejas»</strong>, a la que llegas haciendo clic en tu nombre.',
            ],
        ],
    ],

    'registration' => [
        'title' => 'Registro',
        'items' => [
            'how-to-register' => [
                'question' => '¿Cómo me registro?',
                'answer' => 'Haz clic en el menú <strong>«Registrarse»</strong>. Puedes elegir:<ul><li>una cuenta de Google o Facebook (<strong>«Acceso con Google»</strong>, <strong>«Acceso con Facebook»</strong>),</li><li>tu número de teléfono, si ves el botón <strong>«Registrarse con número de teléfono»</strong>,</li><li>o un correo electrónico y una contraseña mediante el formulario.</li></ul>En todos los casos indicas tu nombre, tu fecha de nacimiento y el país cuyos documentos legales aceptas. Tras registrarte por correo electrónico, debes activar tu cuenta con el enlace del correo que te enviamos.',
            ],
            'password-rules' => [
                'question' => '¿Qué contraseña debo elegir?',
                'answer' => 'Al menos 8 caracteres, con una minúscula, una mayúscula, un número y un carácter especial (por ejemplo, !, @, #). Guardamos tu contraseña cifrada, así que ni siquiera nosotros podemos verla.',
            ],
            'why-birthdate' => [
                'question' => '¿Por qué tengo que indicar mi fecha de nacimiento?',
                'answer' => 'Para comprobar que eres mayor de edad. Los demás usuarios no ven tu fecha de nacimiento. No se puede cambiar más adelante, así que introdúcela con cuidado.',
            ],
            'wrong-birthdate' => [
                'question' => 'He introducido una fecha de nacimiento incorrecta. ¿Se puede corregir?',
                'answer' => 'Desde el sitio no, porque la fecha de nacimiento no se puede modificar después del registro. Escríbenos desde la página <strong>«Reportar un problema»</strong> (categoría «Perfil») y la corregiremos tras acreditar la fecha correcta.',
            ],
            'minimum-age-error' => [
                'question' => '¿Por qué dice que debo tener al menos X años?',
                'answer' => 'Para registrarte debes haber alcanzado la mayoría de edad del país (o estado) elegido. Por defecto es de :min_age años, pero en algunos lugares es mayor, por ejemplo 19 o 21 años en ciertos estados de EE. UU. y provincias de Canadá. Si aún no la has alcanzado, lamentablemente no puedes registrarte.',
            ],
            'which-country' => [
                'question' => '¿Qué país debo elegir al registrarme?',
                'answer' => 'El país en el que vives. Determina qué versión de la política de privacidad y de los términos y condiciones se te aplica. Por defecto, el sitio te sugiere un país según tu ubicación actual.',
            ],
            'email-taken' => [
                'question' => 'Dice que ya existe una cuenta con mi correo electrónico. ¿Qué hago?',
                'answer' => 'Alguien ya se ha registrado con este correo electrónico. Tus opciones:<ul><li>inicia sesión en la página <strong>«Iniciar sesión»</strong>,</li><li>si no recuerdas tu contraseña (o nunca tuviste una porque te registraste con Google, Facebook o un número de teléfono), pide una nueva con el enlace <strong>«¿Ha olvidado su contraseña?»</strong>,</li><li>o accede sin contraseña con el botón <strong>«Acceder con un enlace por correo»</strong>.</li></ul>',
            ],
            'email-rejected' => [
                'question' => '¿Por qué no se acepta mi correo electrónico?',
                'answer' => 'Comprueba que lo has escrito sin errores. No es posible registrarse con direcciones de proveedores de correo temporal (desechable) ni con direcciones bloqueadas por abuso. Usa tu correo real, el que lees con regularidad: ahí te enviamos los mensajes importantes sobre tu cuenta.',
            ],
            'social-registration' => [
                'question' => '¿Puedo registrarme con una cuenta de Google o Facebook?',
                'answer' => 'Sí. De Google o Facebook solo recibimos tu identificador y tu correo electrónico, no tu nombre ni tu foto de perfil, y nunca publicamos nada en tu nombre. Tras acceder, todavía tienes que indicar tu nombre, tu fecha de nacimiento y tu país y aceptar los documentos; si el proveedor no nos facilitó tu correo, también te lo pedimos. Si ya tienes una cuenta confirmada con el mismo correo, vinculamos automáticamente la cuenta de Google o Facebook a ella.',
            ],
            'social-email-exists' => [
                'question' => 'Al registrarme con Google o Facebook dice que ya existe una cuenta con ese correo. ¿Por qué?',
                'answer' => 'Ya existe una cuenta con este correo electrónico, pero aún no se ha confirmado. Por seguridad, en este caso no vinculamos automáticamente los dos métodos de acceso. Inicia sesión en la cuenta existente (con tu contraseña o con un enlace por correo, lo que además confirma la dirección); después, el acceso con Google o Facebook se vinculará automáticamente a esta cuenta.',
            ],
            'phone-registration' => [
                'question' => '¿Puedo registrarme con mi número de teléfono?',
                'answer' => 'Sí, si ves el botón del número de teléfono en la página de inicio de sesión o de registro. Introduce tu número de móvil y el código que recibas por SMS; si todavía no tienes cuenta, indica después tu nombre, tu fecha de nacimiento, tu correo electrónico y tu país. Debes confirmar el correo con el enlace que te enviamos. Por ahora solo podemos enviar SMS a números móviles de ciertos países (por ejemplo, Hungría).',
            ],
            'robot-check' => [
                'question' => 'El registro falla con un error de «no eres un robot» o por demasiados intentos. ¿Qué hago?',
                'answer' => 'Recarga la página y vuelve a intentarlo. Si usas un bloqueador de anuncios o de rastreo, o una VPN, desactívalo temporalmente. Desde una misma red solo se permiten unos pocos intentos de registro por minuto: si has llegado al límite, espera un minuto.',
            ],
            'marketing-consent' => [
                'question' => '¿Es obligatorio aceptar el consentimiento de marketing?',
                'answer' => 'No. Aceptar la política de privacidad y los términos y condiciones es obligatorio, pero el consentimiento de marketing es voluntario: puedes usar el sitio por completo sin él. Si hay una declaración de marketing publicada, más adelante puedes darlo o retirarlo cuando quieras en la tarjeta <strong>«Consentimiento de marketing»</strong> de la página <strong>«Mi cuenta»</strong>.',
            ],
        ],
    ],

    'activation' => [
        'title' => 'Activación de la cuenta (confirmación del correo)',
        'items' => [
            'why-verify' => [
                'question' => '¿Por qué tengo que confirmar mi correo electrónico?',
                'answer' => 'Así sabemos que la dirección es realmente tuya y que solo tú recibes los correos sobre tu cuenta. Hasta que la confirmes, después de iniciar sesión solo podrás acceder a la página de confirmación, a la página <strong>«Mi cuenta»</strong> (por ejemplo, para corregir un correo mal escrito), a la solicitud de una nueva contraseña y a reportar un problema. Si necesitas ayuda, escríbenos desde la página <strong>«Reportar un problema»</strong>, en la categoría «Activación de la cuenta», con o sin la sesión iniciada.',
            ],
            'email-not-received' => [
                'question' => 'No me ha llegado el correo de confirmación. ¿Qué hago?',
                'answer' => '<ul><li>Espera unos minutos y revisa también las carpetas de spam (correo no deseado) y «Promociones».</li><li>En la página de confirmación, comprueba que lo enviamos a la dirección correcta («Hemos enviado el enlace de confirmación a:»). Si la escribiste mal, puedes corregirla en la página <strong>«Mi cuenta»</strong>.</li><li>Pide un nuevo correo con el botón <strong>«Solicitar un nuevo enlace»</strong>.</li><li>Si aun así no llega, usa el enlace <strong>«solicite una nueva contraseña»</strong> de la página de confirmación, o cierra sesión y accede con un enlace por correo: ambas opciones también activan tu cuenta.</li></ul>',
            ],
            'link-expired' => [
                'question' => 'El enlace de confirmación ha caducado o no funciona. ¿Qué hago?',
                'answer' => 'El enlace de confirmación es válido durante :verify_link_minutes minutos. Inicia sesión y pide uno nuevo con el botón <strong>«Solicitar un nuevo enlace»</strong> de la página de confirmación. Usa siempre el enlace del último correo recibido.',
            ],
            'typo-in-email' => [
                'question' => 'Escribí mal mi correo electrónico al registrarme. ¿Qué hago?',
                'answer' => 'No hace falta que vuelvas a registrarte: la página <strong>«Mi cuenta»</strong> también está disponible antes de la confirmación. Con la sesión iniciada, haz clic en tu nombre, abre <strong>«Mi cuenta»</strong>, escribe la dirección correcta en la sección <strong>«Dirección de correo electrónico»</strong> y confírmala con tu contraseña. Enviamos un enlace de confirmación a la nueva dirección: al hacer clic en él, la dirección se cambia y tu cuenta queda activada a la vez. Si te atascas, escríbenos desde la página <strong>«Reportar un problema»</strong> en la categoría «Activación de la cuenta».',
            ],
            'other-device' => [
                'question' => 'He abierto el enlace de confirmación en otro dispositivo o navegador. ¿Es un problema?',
                'answer' => 'No. El enlace de confirmación funciona en cualquier dispositivo, incluso sin iniciar sesión. Tras la confirmación llegas a la página de inicio de sesión (o a la página principal si allí tienes la sesión iniciada).',
            ],
            'resend-limit' => [
                'question' => '¿Cuántas veces puedo pedir un nuevo correo de confirmación?',
                'answer' => 'Unas pocas veces por minuto. Si recibes un mensaje de «demasiados intentos», espera un minuto. Pedir más correos no acelera la entrega; mejor revisa la carpeta de spam.',
            ],
            'social-phone-verification' => [
                'question' => '¿También tengo que confirmar mi correo si me registré con Google, Facebook o un número de teléfono?',
                'answer' => 'Con Google o Facebook normalmente no, porque el proveedor ya ha confirmado tu dirección; pero si no nos la facilitó (y la introdujiste tú), debes confirmarla. Si te registraste con un número de teléfono, siempre debes confirmar el correo indicado con el enlace que te enviamos.',
            ],
        ],
    ],

    'login' => [
        'title' => 'Inicio de sesión',
        'items' => [
            'login-methods' => [
                'question' => '¿De qué formas puedo iniciar sesión?',
                'answer' => 'En la página <strong>«Iniciar sesión»</strong>:<ul><li>con tu correo electrónico y tu contraseña,</li><li>con una cuenta de Google o Facebook,</li><li>sin contraseña, con un enlace de un solo uso enviado por correo,</li><li>con tu número de teléfono y un código SMS, si esta opción está disponible.</li></ul>Puedes ver qué métodos tiene tu cuenta en la sección <strong>«Métodos de inicio de sesión»</strong> de la página <strong>«Mi cuenta»</strong>.',
            ],
            'wrong-credentials' => [
                'question' => 'Recibo el error «Estas credenciales no coinciden con nuestros registros.» ¿Qué hago?',
                'answer' => 'Comprueba tu correo electrónico y tu contraseña (incluida la tecla Bloq Mayús): con el icono del ojo junto al campo de contraseña puedes ver lo que has escrito. Si tu cuenta se creó al registrarte con Google, Facebook o un número de teléfono, no tiene contraseña: accede de la misma forma o establece una contraseña con el enlace <strong>«¿Ha olvidado su contraseña?»</strong>.',
            ],
            'too-many-attempts' => [
                'question' => 'Recibo el mensaje «Demasiados intentos de inicio de sesión». ¿Qué significa?',
                'answer' => 'Tras varios intentos fallidos, bloqueamos temporalmente los nuevos intentos para proteger tu cuenta. Espera el tiempo indicado en el mensaje (normalmente un minuto) o, mientras tanto, accede con un enlace por correo o pide una nueva contraseña.',
            ],
            'forgot-password' => [
                'question' => 'He olvidado mi contraseña. ¿Cómo establezco una nueva?',
                'answer' => 'En la página de inicio de sesión, haz clic en el enlace <strong>«¿Ha olvidado su contraseña?»</strong>, introduce tu correo electrónico y pulsa <strong>«Enviar enlace de restablecimiento de contraseña»</strong>. El enlace del correo es válido durante :reset_link_minutes minutos. Después de guardar la nueva contraseña, iniciamos tu sesión automáticamente y, si tu cuenta aún no estaba activada, también la activamos.',
            ],
            'reset-email-not-received' => [
                'question' => 'No me llega el correo para restablecer la contraseña. ¿Qué hago?',
                'answer' => 'Revisa la carpeta de spam y comprueba que has introducido la dirección con la que te registraste (si no existe ninguna cuenta con esa dirección, la página te lo indica). Puedes pedir un nuevo correo pasado un minuto aproximadamente. Si tu cuenta se creó con Google, Facebook o un número de teléfono con otra dirección de correo, prueba con esa dirección.',
            ],
            'reset-link-invalid' => [
                'question' => '«Este token de restablecimiento de contraseña no es válido.» ¿Qué hago?',
                'answer' => 'El enlace ha caducado (tras :reset_link_minutes minutos), ya se ha usado o has pedido uno más reciente desde entonces. Pide un nuevo enlace en la página <strong>«¿Ha olvidado su contraseña?»</strong> y usa siempre el del último correo.',
            ],
            'login-link' => [
                'question' => '¿Cómo funciona el acceso con un enlace por correo?',
                'answer' => 'Pulsa el botón <strong>«Acceder con un enlace por correo»</strong>, introduce tu correo electrónico y te enviaremos un enlace de acceso. El enlace es válido durante :login_link_minutes minutos y solo se puede usar una vez; al pedir uno nuevo, el anterior deja de funcionar. Ábrelo en el navegador o dispositivo en el que quieras iniciar sesión y pulsa el botón <strong>«Acceder»</strong> (es necesario porque algunos sistemas de correo abren los enlaces automáticamente). También funciona con cuentas registradas con Google, Facebook o un número de teléfono, y además activa una cuenta que aún no esté activada.',
            ],
            'login-link-not-received' => [
                'question' => 'No he recibido el enlace de acceso. ¿Qué hago?',
                'answer' => 'Por seguridad, mostramos el mismo mensaje aunque no exista ninguna cuenta con esa dirección; en ese caso no enviamos ningún correo. Comprueba la dirección y la carpeta de spam; pasados :login_link_resend_seconds segundos puedes pedir un nuevo enlace con el botón <strong>«Enviar un nuevo enlace»</strong> o indicar otra dirección con el botón <strong>«Usar otro correo electrónico»</strong>.',
            ],
            'login-link-invalid' => [
                'question' => '«Este enlace de acceso no es válido, ha caducado o ya se ha usado.» ¿Qué hago?',
                'answer' => 'Pide un nuevo enlace: solo es válido el último que hayas pedido, durante :login_link_minutes minutos y una sola vez. Pulsa el botón <strong>«Acceder»</strong> en el mismo navegador en el que abriste el enlace.',
            ],
            'phone-login' => [
                'question' => '¿Cómo inicio sesión con mi número de teléfono?',
                'answer' => 'Si está disponible, pulsa el botón <strong>«Acceder o registrarse con número de teléfono»</strong> e introduce tu número de móvil en formato internacional (+36 30 123 4567) o nacional. El código que recibes por SMS es válido durante :sms_code_minutes minutos y solo se puede usar una vez. Solo puedes acceder así a una cuenta existente si antes has añadido el número a tu cuenta (<strong>«Mi cuenta»</strong> → <strong>«Añadir número de teléfono»</strong>); de lo contrario, tras el código puedes registrar una cuenta nueva.',
            ],
            'sms-not-received' => [
                'question' => 'No me llega el código SMS. ¿Qué hago?',
                'answer' => '<ul><li>Comprueba que has introducido bien el número y que tienes cobertura.</li><li>Pasados :sms_resend_seconds segundos, pide un nuevo código con el botón <strong>«Enviar un nuevo código»</strong>.</li><li>Enviamos como máximo :sms_daily_limit SMS a un mismo número en 24 horas: si has llegado al límite, inténtalo mañana o accede de otra forma.</li><li>Si recibes el mensaje «Por ahora no podemos enviar SMS a este país.», el país de tu número no es compatible.</li></ul>',
            ],
            'sms-code-invalid' => [
                'question' => '«El código es incorrecto o ha caducado.» ¿Qué hago?',
                'answer' => 'Introduce siempre el último código recibido, dentro de los :sms_code_minutes minutos. Tras varios intentos erróneos el código deja de ser válido: pide entonces uno nuevo con el botón <strong>«Enviar un nuevo código»</strong>.',
            ],
            'social-login-failed' => [
                'question' => 'No consigo acceder con Google o Facebook. ¿Qué hago?',
                'answer' => 'Si recibes el mensaje «Error al iniciar sesión, inténtelo de nuevo.»: permite las cookies y las ventanas emergentes, no canceles la pantalla de permisos de Google/Facebook y comprueba que has iniciado sesión en la cuenta de Google o Facebook correcta. Vuelve a intentarlo o accede con un enlace por correo. Si antes te registraste con contraseña y la misma dirección pero aún no la has confirmado, primero debes confirmarla.',
            ],
            'password-for-social-account' => [
                'question' => 'Me registré con Google (o Facebook, o con el teléfono), pero también quiero entrar con contraseña. ¿Cómo?',
                'answer' => 'En la página <strong>«Mi cuenta»</strong>, sección <strong>«Establecer una contraseña»</strong>: primero confirmamos que eres tú con un código enviado por correo y después puedes establecer la contraseña. También puedes hacerlo con el enlace <strong>«¿Ha olvidado su contraseña?»</strong>. A partir de entonces podrás acceder también con tu correo electrónico y tu contraseña.',
            ],
            'remember-me' => [
                'question' => '¿Qué significa «Recordarme»?',
                'answer' => 'Si lo marcas, tu sesión sigue iniciada en ese dispositivo aunque cierres el navegador, así no tienes que iniciar sesión cada vez. Actívalo solo en tu propio dispositivo, nunca en un ordenador compartido o público.',
            ],
            'logout' => [
                'question' => '¿Cómo cierro sesión?',
                'answer' => 'Haz clic en tu nombre en la esquina superior derecha y después en <strong>«Cerrar sesión»</strong>, al final del menú. En los dispositivos compartidos, cierra siempre la sesión.',
            ],
            'redirected-after-login' => [
                'question' => 'Después de iniciar sesión no llego a la página principal, sino a otra página. ¿Por qué?',
                'answer' => 'Primero tienes que completar algunos pasos: confirmar tu correo electrónico, completar tu perfil o aceptar una nueva versión de los documentos legales. Si ves la página «Su cuenta está suspendida», lee la sección «Suspensión y apelación»; si ves la página «Esta región no está disponible temporalmente», lee la sección «Viajes y cambio de región».',
            ],
        ],
    ],

    'profile' => [
        'title' => 'Perfil',
        'items' => [
            'change-nickname' => [
                'question' => '¿Cómo cambio mi nombre?',
                'answer' => 'Haz clic en tu nombre, luego en <strong>«Mi perfil»</strong>, modifica el campo <strong>«Nombre»</strong> y pulsa <strong>«Guardar»</strong>. Puedes cambiarlo en cualquier momento.',
            ],
            'upload-photo' => [
                'question' => '¿Cómo subo una foto de perfil?',
                'answer' => 'En la sección <strong>«Foto de perfil»</strong> de la página <strong>«Mi perfil»</strong>, arrastra una imagen o haz clic para buscarla. Ajusta el recorte redondo con el control <strong>«Ampliación»</strong> y moviendo la imagen, y luego pulsa <strong>«Guardar»</strong>. Formatos admitidos: JPG, PNG, GIF, BMP, WEBP y AVIF, hasta 8 MB y 2048 × 2048 píxeles.',
            ],
            'photo-upload-failed' => [
                'question' => '«No se pudo subir la imagen.» ¿Cuál puede ser el problema?',
                'answer' => '<ul><li>La imagen es demasiado grande: como máximo 8 MB y 2048 × 2048 píxeles. Redúcela o haz una captura de pantalla de ella.</li><li>El formato no es compatible (por ejemplo, las fotos HEIC del iPhone): guárdala como JPG.</li><li>Has subido demasiadas imágenes en poco tiempo: espera unos minutos.</li></ul>',
            ],
            'photo-rules' => [
                'question' => '¿Qué tipo de foto puedo subir?',
                'answer' => 'Solo una foto apropiada de ti mismo. Están prohibidas las imágenes con desnudos, violencia o contenido ofensivo, así como las fotos de otras personas. Los usuarios pueden denunciar estos perfiles, y saltarse las normas puede llevar a la suspensión de la cuenta.',
            ],
            'change-birthdate' => [
                'question' => '¿Puedo cambiar mi fecha de nacimiento?',
                'answer' => 'No, la fecha de nacimiento no se puede modificar después del registro. Si te equivocaste, escríbenos desde la página <strong>«Reportar un problema»</strong> en la categoría «Perfil».',
            ],
        ],
    ],

    'notifications' => [
        'title' => 'Notificaciones',
        'items' => [
            'enable-push' => [
                'question' => '¿Cómo activo las notificaciones push?',
                'answer' => 'Haz clic en tu nombre, abre <strong>«Notificaciones»</strong> y activa el interruptor <strong>«Notificaciones push»</strong>; el navegador te pedirá permiso: elige «Permitir». El ajuste se aplica por navegador, así que tienes que activarlo por separado en cada dispositivo.',
            ],
            'push-denied' => [
                'question' => 'Dice que las notificaciones de este sitio están bloqueadas en mi navegador. ¿Qué hago?',
                'answer' => 'Denegaste el permiso anteriormente. Haz clic en el icono del candado junto a la barra de direcciones, permite las notificaciones en la configuración del sitio y recarga la página. Revisa también los ajustes de notificaciones de tu sistema operativo (por ejemplo, el modo «No molestar»).',
            ],
            'push-unsupported' => [
                'question' => '¿Por qué no puedo activar las notificaciones push?',
                'answer' => 'Las notificaciones push necesitan una conexión segura (https://) y un navegador que las admita. En iPhone y iPad, los navegadores solo admiten de forma limitada las notificaciones push web, por lo que es posible que no puedan activarse allí. Si el sitio indica que la función no está configurada, no está disponible temporalmente: inténtalo más tarde.',
            ],
            'push-not-arriving' => [
                'question' => 'He activado las notificaciones push, pero no recibo ninguna. ¿Qué hago?',
                'answer' => '<ul><li>Comprueba que no se ha revocado el permiso del navegador (icono del candado).</li><li>Desactiva el modo «No molestar» o de ahorro de batería de tu sistema.</li><li>En el ordenador, el navegador tiene que estar abierto.</li><li>Desactiva y vuelve a activar el interruptor <strong>«Notificaciones push»</strong>.</li></ul>',
            ],
            'disable-push' => [
                'question' => '¿Cómo desactivo las notificaciones push?',
                'answer' => 'Con el interruptor <strong>«Notificaciones push»</strong> de la página <strong>«Notificaciones»</strong>: después ya no enviamos notificaciones push a este dispositivo. El permiso del navegador se mantiene; si también quieres retirarlo, usa el icono del candado junto a la barra de direcciones. Si bloqueas las notificaciones en el navegador, el interruptor lo refleja automáticamente.',
            ],
            'emails' => [
                'question' => '¿Qué correos enviáis?',
                'answer' => 'Solo correos relacionados con tu cuenta: confirmación del correo, enlace de acceso, restablecimiento de contraseña, cambio de correo electrónico, códigos de confirmación, problemas de pago y confirmación del pago, facturas, confirmación del desistimiento, respuestas a tus reportes, el resultado de tus denuncias, suspensión y decisiones sobre apelaciones. No se pueden desactivar. Solo podemos enviarte correos publicitarios si has dado tu consentimiento de marketing por separado. Puedes retirar tu consentimiento de marketing en cualquier momento en la página <strong>«Mi cuenta»</strong>.',
            ],
        ],
    ],

    'account' => [
        'title' => 'Configuración de la cuenta',
        'items' => [
            'where-settings' => [
                'question' => '¿Dónde encuentro la configuración de mi cuenta?',
                'answer' => 'Haz clic en tu nombre en la esquina superior derecha y después en <strong>«Mi cuenta»</strong>. Ahí gestionas tu correo electrónico, tus métodos de inicio de sesión, tu contraseña, la apariencia y el idioma, los usuarios bloqueados y tu consentimiento de marketing, y puedes descargar tus datos y eliminar tu cuenta.',
            ],
            'change-email' => [
                'question' => '¿Cómo cambio mi correo electrónico?',
                'answer' => 'En la sección <strong>«Dirección de correo electrónico»</strong> de la página <strong>«Mi cuenta»</strong>, escribe dos veces la nueva dirección (y, si tu cuenta tiene contraseña, también tu contraseña actual) y pulsa <strong>«Cambiar dirección de correo electrónico»</strong>. El enlace enviado a la nueva dirección es válido durante 60 minutos; el cambio solo se aplica al hacer clic en él, y hasta entonces se mantiene tu dirección anterior. Puedes cancelar un cambio pendiente con el botón <strong>«Cancelar»</strong>.',
            ],
            'email-change-link' => [
                'question' => 'No me ha llegado el correo de confirmación a la nueva dirección o el enlace ha caducado. ¿Qué hago?',
                'answer' => 'Revisa la carpeta de spam y comprueba que escribiste bien la dirección. El enlace es válido durante 60 minutos: si ha caducado, vuelve a introducir la nueva dirección. Si mientras tanto otra cuenta ha empezado a usar esa dirección, el cambio no se puede completar; en ese caso indica otra dirección.',
            ],
            'change-password' => [
                'question' => '¿Cómo cambio mi contraseña?',
                'answer' => 'En la sección <strong>«Contraseña»</strong> de la página <strong>«Mi cuenta»</strong>, escribe tu contraseña actual y después dos veces la nueva, y pulsa <strong>«Cambiar contraseña»</strong>. La nueva contraseña debe tener al menos 8 caracteres e incluir minúsculas, mayúsculas, un número y un carácter especial.',
            ],
            'set-password' => [
                'question' => 'Inicio sesión sin contraseña. ¿Cómo establezco una?',
                'answer' => 'En la sección <strong>«Establecer una contraseña»</strong> de la página <strong>«Mi cuenta»</strong>, pulsa primero el botón de confirmación con código por correo: te enviaremos un código de 6 dígitos a tu correo electrónico (válido durante :confirm_code_minutes minutos). Tras introducir el código, escribe dos veces la nueva contraseña y pulsa <strong>«Establecer contraseña»</strong>. A partir de entonces podrás acceder también con tu correo electrónico y tu contraseña.',
            ],
            'reconfirm-identity' => [
                'question' => '¿Por qué me vuelve a pedir la contraseña o me envía un código por correo?',
                'answer' => 'Antes de acciones delicadas (cambiar el correo electrónico, cambiar o establecer una contraseña, eliminar la cuenta), comprobamos de nuevo por seguridad que eres tú: con tu contraseña si tu cuenta la tiene, o con un código enviado por correo si no la tiene. Después no te lo volvemos a pedir durante :reconfirm_minutes minutos. Tras demasiados códigos erróneos, no puedes volver a intentarlo durante :confirm_lockout_minutes minutos.',
            ],
            'sign-in-methods' => [
                'question' => '¿Dónde veo de qué formas puedo iniciar sesión?',
                'answer' => 'En la sección <strong>«Métodos de inicio de sesión»</strong> de la página <strong>«Mi cuenta»</strong>: correo electrónico y contraseña, cuenta de Google, cuenta de Facebook y tu número de teléfono (parcialmente oculto), con la fecha en que se vinculó cada uno.',
            ],
            'link-social' => [
                'question' => '¿Cómo vinculo mi cuenta con mi cuenta de Google o Facebook?',
                'answer' => 'Cierra sesión y, en la página de inicio de sesión, accede con Google o Facebook. Si el correo de tu cuenta de Google o Facebook coincide con el de tu cuenta (y ya está confirmado), las vinculamos automáticamente. Con otro correo se crearía una cuenta nueva, así que en ese caso no completes el registro.',
            ],
            'unlink-social' => [
                'question' => '¿Puedo desvincular mi cuenta de Google o Facebook?',
                'answer' => 'Sí. En la sección <strong>«Métodos de inicio de sesión»</strong> de la página <strong>«Mi cuenta»</strong>, pulsa <strong>«Desvincular»</strong> junto a la cuenta de Google o Facebook y confirma. Solo se puede desvincular si te queda otro método de inicio de sesión (contraseña, otra cuenta social, número de teléfono o el enlace de acceso por correo); si no, establece primero una contraseña. Importante: si más adelante vuelves a acceder con la misma cuenta de Google o Facebook, tu cuenta se vinculará de nuevo. Si también quieres retirar el acceso desde Google o Facebook, hazlo allí, en los permisos de aplicaciones.',
            ],
            'add-phone' => [
                'question' => '¿Cómo añado un número de teléfono a mi cuenta?',
                'answer' => 'Si el acceso por teléfono está disponible, pulsa el botón <strong>«Añadir número de teléfono»</strong> en la sección <strong>«Métodos de inicio de sesión»</strong> de la página <strong>«Mi cuenta»</strong>, introduce el número, escribe el código recibido por SMS y pulsa <strong>«Verificar y guardar»</strong>. Usamos el número solo para iniciar sesión, lo guardamos cifrado y los demás usuarios no lo ven.',
            ],
            'phone-taken' => [
                'question' => '«Este número de teléfono ya pertenece a otra cuenta.» ¿Qué hago?',
                'answer' => 'Un número solo puede pertenecer a una cuenta. Si la otra cuenta también es tuya, elimina allí el número y después añádelo a esta. Si no es tuya, escríbenos desde la página <strong>«Reportar un problema»</strong>.',
            ],
            'remove-phone' => [
                'question' => '¿Cómo elimino o cambio mi número de teléfono?',
                'answer' => 'En la página <strong>«Mi cuenta»</strong>, pulsa el botón <strong>«Eliminar»</strong> junto al número de teléfono y confirma. Así el número se borra de tu cuenta y ya no podrás acceder por SMS. Para usar un número nuevo, añádelo después con el botón <strong>«Añadir número de teléfono»</strong>.',
            ],
            'export-data' => [
                'question' => '¿Cómo descargo mis datos?',
                'answer' => 'Con el botón <strong>«Descargar mis datos»</strong> de la página <strong>«Mi cuenta»</strong> obtienes un archivo JSON con los datos guardados de tu cuenta: perfil, métodos de inicio de sesión, declaraciones legales aceptadas, datos de facturación, facturas, suscripciones e historial de pagos. Puede solicitarse como máximo 3 veces por hora.',
            ],
            'delete-account' => [
                'question' => '¿Cómo elimino mi cuenta?',
                'answer' => 'Al final de la página <strong>«Mi cuenta»</strong>, en la sección <strong>«Zona de peligro»</strong>, pulsa <strong>«Eliminar cuenta»</strong>, lee la información, marca la casilla para confirmar que la has entendido y confirma (podemos pedirte tu contraseña o un código por correo). Tus datos personales (nombre, correo electrónico, número de teléfono, perfil, foto) se borran o anonimizan, y ya no podrás iniciar sesión. La eliminación no se puede deshacer.',
            ],
            'delete-what-remains' => [
                'question' => '¿Qué se conserva de mí después de eliminar mi cuenta?',
                'answer' => 'Debemos conservar las facturas y los datos de las transacciones de pago por las normas contables. Si tu cuenta realizó compras, para prevenir abusos conservamos durante :abuse_retention_months meses una huella irreversible (hash) de tu correo electrónico y de tu tarjeta bancaria.',
            ],
            'delete-with-subscription' => [
                'question' => '¿Qué pasa con mi suscripción si elimino mi cuenta?',
                'answer' => 'Al eliminar la cuenta, tu suscripción termina de inmediato y no se reembolsa el periodo restante ya pagado. Si aún no han pasado :withdrawal_days días desde tu compra y quieres ejercer tu derecho de desistimiento, hazlo <strong>antes</strong> de eliminar la cuenta, en la página <strong>«Mis suscripciones»</strong>: después de la eliminación ya no podremos identificarte. Si simplemente no quieres seguir pagando, basta con cancelar la suscripción.',
            ],
            're-register' => [
                'question' => '¿Puedo volver a registrarme con el mismo correo después de eliminar mi cuenta?',
                'answer' => 'Sí. Sin embargo, si tu cuenta eliminada realizó compras, durante :abuse_retention_months meses no concedemos a la nueva cuenta otro reembolso de autoservicio (tu derecho legal de desistimiento se mantiene igualmente: en ese caso escribe al servicio de atención al cliente).',
            ],
        ],
    ],

    'subscription' => [
        'title' => 'Planes y suscripción',
        'items' => [
            'plans' => [
                'question' => '¿Qué planes hay y qué ofrecen?',
                'answer' => '<ul><li><strong>Free:</strong> las funciones básicas.</li><li><strong>Standard</strong>, <strong>Premium</strong> y <strong>Platinum:</strong> límites cada vez más altos y funciones adicionales.</li></ul>Puedes ver los precios mensuales actuales en tu moneda en la página de planes.',
            ],
            'how-to-subscribe' => [
                'question' => '¿Cómo me suscribo?',
                'answer' => 'Haz clic en tu nombre, después en <strong>«Mis suscripciones»</strong> y en el botón <strong>«Ver planes»</strong>. Elige un plan con el botón <strong>«Elegir plan»</strong>; si aún no has indicado tus datos de facturación, te los pediremos primero y luego pagarás en la página de pago segura de Stripe. Después te redirigimos de vuelta; el procesamiento del pago suele tardar unos segundos.',
            ],
            'renewal' => [
                'question' => '¿Cómo se renueva la suscripción?',
                'answer' => 'Cada mes, automáticamente, con el mismo método de pago, hasta que la canceles. Emitimos una factura por cada renovación, que también encontrarás en la página <strong>«Mis facturas»</strong>.',
            ],
            'upgrade' => [
                'question' => '¿Cómo cambio a un plan superior?',
                'answer' => 'En la página de planes, elige el plan superior con el botón <strong>«Elegir plan»</strong>. En ese caso solo cobramos de inmediato la diferencia de precio entre los dos planes correspondiente al periodo restante, no el precio completo del nuevo plan, y el nuevo cupo se aplica al instante. La fecha de renovación no cambia.',
            ],
            'downgrade' => [
                'question' => '¿Cómo cambio a un plan inferior?',
                'answer' => 'No se puede cambiar directamente a un plan inferior o igual. Cancela tu suscripción actual (sigue activa hasta el final del periodo) y después elige el plan inferior en la página de planes.',
            ],
            'cancel' => [
                'question' => '¿Cómo cancelo mi suscripción?',
                'answer' => 'En la página <strong>«Mis suscripciones»</strong>, pulsa <strong>«Cancelar suscripción»</strong> y confirma. Tu suscripción sigue activa hasta el final del periodo pagado («cancelada - activa hasta el fecha»); después no se renueva y no te cobramos más. También puedes cancelarla en la página de Stripe mediante el botón <strong>«Gestionar método de pago»</strong>.',
            ],
            'undo-cancel' => [
                'question' => 'He cambiado de opinión después de cancelar. ¿Puedo deshacerlo?',
                'answer' => 'No hay un botón para deshacerlo. Una suscripción cancelada sigue vigente hasta el final del periodo pagado; si antes de esa fecha cambias a un plan superior, la suscripción vuelve a renovarse automáticamente. Una vez terminado el periodo, puedes volver a suscribirte a cualquier plan en la página de planes.',
            ],
            'subscription-ended' => [
                'question' => '¿Qué pasa cuando termina mi suscripción?',
                'answer' => 'Vuelves a los cupos del plan Free.',
            ],
            'refund' => [
                'question' => '¿Puedo pedir un reembolso?',
                'answer' => 'Para una suscripción activa y no cancelada, con el botón <strong>«Solicitar reembolso»</strong> de la página <strong>«Mis suscripciones»</strong>: te reembolsamos el importe proporcional a la parte restante del periodo actual y tu suscripción termina de inmediato. Si el periodo ya ha terminado, no hay nada que reembolsar. Si tu correo electrónico o tu tarjeta bancaria ya estuvieron asociados a una cuenta con compras, no podemos conceder un reembolso de autoservicio: en ese caso escribe al servicio de atención al cliente.',
            ],
            'withdrawal' => [
                'question' => '¿Puedo desistir de la compra con el derecho de desistimiento de 14 días?',
                'answer' => 'Si tu dirección de facturación (o, si no la hay, el país indicado al registrarte) está en la Unión Europea, sí, dentro de los :withdrawal_days días siguientes a la contratación de la suscripción: en la página <strong>«Mis suscripciones»</strong>, pulsa <strong>«Desisto del contrato»</strong> y confirma. Tu suscripción termina de inmediato, te reembolsamos el importe íntegro pagado sin deducciones al método de pago utilizado (según tu banco, aparece en unos días) y te enviamos una confirmación por correo. Una vez enviado, el desistimiento no se puede deshacer.',
            ],
            'withdrawal-not-visible' => [
                'question' => 'No veo el botón «Desisto del contrato». ¿Por qué?',
                'answer' => 'El botón solo aparece si tienes una suscripción activa, han pasado menos de :withdrawal_days días desde que la contrataste, tu dirección de facturación está en la Unión Europea y todavía no has enviado un desistimiento para ella. Si crees que tienes derecho, escríbenos desde la página <strong>«Reportar un problema»</strong>.',
            ],
            'withdrawal-manual' => [
                'question' => 'Después de desistir, dice que el reembolso se está procesando. ¿Cuándo lo recibiré?',
                'answer' => 'En determinados casos (por ejemplo, si tu correo o tu tarjeta ya estuvieron asociados a una compra), un miembro de nuestro equipo procesa el reembolso. Por ley, lo reembolsamos como muy tarde en 14 días al método de pago utilizado. Puedes ver el estado en la página <strong>«Mis suscripciones»</strong>.',
            ],
        ],
    ],

    'billing' => [
        'title' => 'Pagos y facturas',
        'items' => [
            'billing-details' => [
                'question' => '¿Por qué tengo que indicar datos de facturación y dónde lo hago?',
                'answer' => 'Emitimos una factura por cada pago, así que antes del primer pago debes indicar tus datos de facturación. Haz clic en tu nombre y después en <strong>«Datos de facturación»</strong>. Obligatorio: nombre / razón social, país, código postal, ciudad y dirección (y el estado en el caso de EE. UU.). El correo de facturación es opcional: si lo dejas vacío, enviamos la factura al correo de tu cuenta.',
            ],
            'currency' => [
                'question' => '¿En qué moneda pago?',
                'answer' => 'Según el país de tu dirección de facturación: en Hungría en forintos (HUF), en los demás países de la Unión Europea en euros (EUR), en EE. UU. en dólares (USD), en Australia en dólares australianos (AUD) y en otros países en forintos. Mientras no hayas indicado una dirección de facturación, mostramos los precios según tu ubicación actual. Si tu tarjeta está en otra moneda, la conversión la hace tu banco.',
            ],
            'payment-methods' => [
                'question' => '¿Cómo puedo pagar?',
                'answer' => 'El pago se realiza en la página de pago segura de Stripe, con tarjeta bancaria o con los demás métodos de pago que se ofrezcan allí en tu país. Los datos de tu tarjeta los gestiona Stripe: nosotros no los vemos ni los guardamos.',
            ],
            'change-card' => [
                'question' => '¿Cómo cambio mi tarjeta bancaria?',
                'answer' => 'En la página <strong>«Mis suscripciones»</strong>, pulsa <strong>«Gestionar método de pago»</strong>: en la página segura de Stripe puedes cambiar tu tarjeta y consultar tus facturas de Stripe. Está disponible después de tu primer pago.',
            ],
            'invoices' => [
                'question' => '¿Dónde encuentro mis facturas?',
                'answer' => 'Haz clic en tu nombre y después en <strong>«Mis facturas»</strong>. Ahí ves tus facturas y notas de crédito con su número y su estado; puedes abrirlas con los enlaces <strong>«Ver»</strong> y <strong>«Descargar»</strong> (PDF). También enviamos la factura por correo a tu correo de facturación (o, si no lo hay, al correo de tu cuenta).',
            ],
            'wrong-invoice-data' => [
                'question' => 'Mi factura tiene datos incorrectos. ¿Qué hago?',
                'answer' => 'Corrige tus datos en la página <strong>«Datos de facturación»</strong>: se aplicará a las próximas facturas. Para corregir una factura ya emitida, escríbenos desde la página <strong>«Reportar un problema»</strong> indicando el número de factura.',
            ],
            'company-invoice' => [
                'question' => '¿Puedo pedir una factura a nombre de mi empresa?',
                'answer' => 'Puedes indicar el nombre de la empresa en el campo <strong>«Nombre / razón social»</strong> y su dirección en los campos de dirección. Por ahora no hay un campo para el número de identificación fiscal: si necesitas una factura con ese dato, escríbenos desde la página <strong>«Reportar un problema»</strong> antes de pagar.',
            ],
            'payment-history' => [
                'question' => '¿Dónde veo mis pagos?',
                'answer' => 'Haz clic en tu nombre y después en <strong>«Historial de pagos»</strong>. Ahí ves cada evento de pago (suscripción iniciada, renovada, cambio de plan, reembolso, etc.) con fecha, importe y estado; al hacer clic en un elemento, también ves los detalles de la transacción.',
            ],
            'payment-processing' => [
                'question' => '«Su pago se está procesando.» ¿Cuánto tarda?',
                'answer' => 'Normalmente unos segundos; la página se actualiza sola. Si no cambia durante mucho tiempo, consulta la página <strong>«Historial de pagos»</strong> o recarga la página. No inicies un nuevo pago mientras no esté claro el estado del anterior.',
            ],
            'payment-cancelled' => [
                'question' => 'He cancelado el pago. ¿Me han cobrado?',
                'answer' => 'No. Si cancelas el pago en la página de pago de Stripe, verás el mensaje «Ha cancelado el pago.» y no se te cobra nada. Puedes volver a empezar en cualquier momento desde la página de planes.',
            ],
            'payment-failed' => [
                'question' => 'El pago o la renovación ha fallado. ¿Qué hago?',
                'answer' => 'Si tu tarjeta rechaza el cargo al renovar, te enviamos un correo con el asunto «Su pago no se ha podido procesar». Comprueba el saldo y el límite de tu tarjeta y que tenga habilitados los pagos en línea, y después actualiza tu método de pago con el botón <strong>«Gestionar método de pago»</strong> de la página <strong>«Mis suscripciones»</strong> para que tu suscripción no se interrumpa.',
            ],
            'payment-3ds' => [
                'question' => 'Mi banco me pide confirmar el pago (3D Secure). ¿Qué hago?',
                'answer' => 'En ese caso te enviamos un correo con el asunto «Se requiere una acción para su pago»: pulsa en él el botón <strong>«Confirmar pago»</strong> y autoriza el pago en la aplicación de tu banco o con un código SMS. Sin confirmación, el pago no se completa.',
            ],
            'unknown-charge' => [
                'question' => 'Me han cobrado dos veces o no reconozco un cargo. ¿Qué hago?',
                'answer' => 'Consulta las páginas <strong>«Historial de pagos»</strong> y <strong>«Mis facturas»</strong>: al cambiar a un plan superior, por ejemplo, aparece un cargo aparte por la diferencia proporcional. Los importes que el banco solo retiene (pendientes) se liberan solos en unos días. Si después sigues viendo un error, escríbenos desde la página <strong>«Reportar un problema»</strong> antes de reclamar el cargo a tu banco: así podremos resolverlo más rápido.',
            ],
            'refund-arrival' => [
                'question' => '¿Cuándo llega el reembolso?',
                'answer' => 'Iniciamos el reembolso al método de pago utilizado; según el banco, suele aparecer en tu cuenta en unos días hábiles. Por el reembolso emitimos una nota de crédito, que encontrarás en la página <strong>«Mis facturas»</strong>.',
            ],
        ],
    ],

    'suspension' => [
        'title' => 'Suspensión y apelación',
        'items' => [
            'why-suspended' => [
                'question' => '¿Por qué se ha suspendido mi cuenta?',
                'answer' => 'Por la investigación de una denuncia o por incumplir las condiciones de uso. Puedes ver el motivo en la página «Su cuenta está suspendida», que aparece al iniciar sesión, y en el correo que te enviamos sobre la suspensión.',
            ],
            'what-can-i-do' => [
                'question' => '¿Qué puedo hacer durante la suspensión?',
                'answer' => 'Solo puedes acceder a la página de apelación: ahí puedes presentar una apelación, cerrar sesión y, si tienes derecho, desistir de tu suscripción.',
            ],
            'how-to-appeal' => [
                'question' => '¿Cómo presento una apelación?',
                'answer' => 'Inicia sesión: en la página «Su cuenta está suspendida», explica en el campo <strong>«Mensaje de la apelación»</strong> por qué crees que se ha cometido un error (como máximo 2000 caracteres) y pulsa <strong>«Enviar apelación»</strong>. Solo puedes tener una apelación en revisión a la vez. Te enviaremos la decisión por correo; si la aceptamos, tu cuenta vuelve a poder usarse con normalidad.',
            ],
            'appeal-denied' => [
                'question' => 'Han rechazado mi apelación. ¿Qué puedo hacer?',
                'answer' => 'Puedes ver los motivos del rechazo en el correo y en la página de apelación («Mensaje sobre su apelación anterior»). Si puedes aportar información nueva, puedes presentar allí una nueva apelación.',
            ],
            'billing-during-suspension' => [
                'question' => '¿Qué pasa con mi suscripción durante la suspensión?',
                'answer' => 'Mientras dura la suspensión, la facturación de tu suscripción queda en pausa y no te cobramos. Si rechazamos tu apelación, o si la suspensión dura más de :suspension_cancel_days días sin ninguna apelación en revisión, cancelamos tu suscripción; en ese caso no reembolsamos el periodo ya pagado. Dentro de los :withdrawal_days días siguientes a tu compra, tu derecho legal de desistimiento se mantiene incluso durante la suspensión («Iniciar desistimiento»).',
            ],
        ],
    ],

    'legal' => [
        'title' => 'Documentos legales y privacidad',
        'items' => [
            'where-documents' => [
                'question' => '¿Dónde puedo leer los términos y condiciones y la política de privacidad?',
                'answer' => 'En el enlace <strong>«Documentos legales»</strong> al pie de la página, en la versión actual que se te aplica (según tu país o región). Los datos del proveedor están en el enlace <strong>«Aviso legal»</strong>.',
            ],
            'accept-again' => [
                'question' => '¿Por qué me pide aceptar de nuevo las declaraciones?',
                'answer' => 'Cuando se publica una nueva versión de la política de privacidad o de los términos y condiciones, debes aceptarla para seguir usando el sitio. Léelas y pulsa <strong>«Aceptar declaración(es)»</strong>. El consentimiento de marketing sigue siendo voluntario.',
            ],
            'acceptance-history' => [
                'question' => '¿Dónde veo qué he aceptado y cuándo?',
                'answer' => 'Con la sesión iniciada, en la página <strong>«Documentos legales»</strong> del pie de la página, en la tarjeta <strong>«Mis declaraciones aceptadas»</strong>, o en la sección <strong>«Declaraciones legales»</strong> de la página <strong>«Mi cuenta»</strong>. El registro muestra la fecha, el documento, la versión, el país, el idioma y la dirección IP; la retirada del consentimiento de marketing también aparece ahí. La misma información está en el archivo de <strong>«Descargar mis datos»</strong>.',
            ],
            'withdraw-marketing' => [
                'question' => '¿Cómo retiro mi consentimiento de marketing?',
                'answer' => 'Haz clic en tu nombre, abre la página <strong>«Mi cuenta»</strong> y, en la tarjeta <strong>«Consentimiento de marketing»</strong>, pulsa <strong>«Retirar consentimiento»</strong>. La retirada es inmediata, queda registrada en el historial de tus declaraciones aceptadas y no afecta a tu cuenta ni al uso del servicio. En el mismo lugar puedes volver a dar tu consentimiento con el botón <strong>«Doy mi consentimiento»</strong>. La tarjeta solo aparece si hay una declaración de marketing publicada para tu país.',
            ],
            'data-sharing' => [
                'question' => '¿Compartís mis datos?',
                'answer' => 'No vendemos tus datos. Para prestar el servicio recurrimos a encargados del tratamiento contratados (por ejemplo, Stripe para los pagos con tarjeta, un proveedor de facturación para las facturas y Amazon Web Services para el envío de SMS). De Google y Facebook solo recibimos tu identificador y tu correo electrónico, y nunca publicamos nada en tu nombre. Los detalles están en la política de privacidad.',
            ],
            'gdpr-rights' => [
                'question' => '¿Cómo ejerzo mis derechos de protección de datos?',
                'answer' => '<ul><li><strong>Acceso y portabilidad:</strong> «Descargar mis datos» en la página Mi cuenta.</li><li><strong>Rectificación:</strong> en las páginas Perfil y Mi cuenta; lo que no puedas cambiar allí, desde la página de reportes.</li><li><strong>Supresión:</strong> «Eliminar cuenta» en la página Mi cuenta.</li><li><strong>Oposición, limitación y otras solicitudes:</strong> escríbenos desde la página de reportes.</li></ul>Los detalles están en la política de privacidad.',
            ],
        ],
    ],

    'support' => [
        'title' => 'Reportes y atención al cliente',
        'items' => [
            'how-to-report-issue' => [
                'question' => '¿Cómo reporto un error o un problema?',
                'answer' => 'Haz clic en el enlace <strong>«Reportar un problema»</strong> al pie de la página y elige a qué parte del sitio afecta tu problema. Primero te mostramos las preguntas frecuentes relacionadas; si no te ayudan, con la sesión iniciada puedes preguntar al asistente de IA (si está disponible) o rellenar el formulario: asunto (opcional) y descripción detallada del problema (como máximo 4000 caracteres), y luego <strong>«Enviar reporte»</strong>.',
            ],
            'report-as-guest' => [
                'question' => '¿Puedo escribiros sin iniciar sesión?',
                'answer' => 'Sí, pero solo sobre problemas relacionados con el registro, la activación de la cuenta y el inicio de sesión (u «Otro»), y debes indicar tu correo electrónico para que podamos responderte. Para cualquier otro tema, inicia sesión.',
            ],
            'ai-assistant' => [
                'question' => '¿Qué puede hacer el asistente de IA?',
                'answer' => 'Ofrece ayuda breve y práctica sobre el tema elegido y responde en el idioma en el que escribes. No puede hacer cambios en tu cuenta ni conceder reembolsos: en esos casos, escríbenos. Tras unas pocas (:ai_questions_before_email) preguntas aparece el botón <strong>«Prefiero escribir un correo electrónico»</strong>; la conversación se adjunta entonces a tu reporte, así que no tienes que volver a escribirlo todo.',
            ],
            'my-tickets' => [
                'question' => '¿Dónde veo mis reportes y las respuestas?',
                'answer' => 'Haz clic en tu nombre y después en <strong>«Mis comentarios/quejas»</strong>. Ahí ves el estado de tus reportes («Nuevo», «Respondido», «Cerrado») y, al abrirlos, nuestra respuesta. También te enviamos un correo cuando respondemos.',
            ],
            'response-time' => [
                'question' => '¿Cuánto se tarda en recibir respuesta?',
                'answer' => 'Intentamos responder a cada reporte lo antes posible. En cuanto respondemos, recibes un correo y la respuesta aparece también en la página «Mis comentarios/quejas».',
            ],
            'report-limit' => [
                'question' => '¿Por qué no puedo enviar otro reporte?',
                'answer' => 'Para prevenir abusos, se pueden enviar como máximo 5 reportes por hora. Espera un poco o describe todos tus problemas en un único reporte.',
            ],
            'report-language' => [
                'question' => '¿En qué idioma puedo escribir?',
                'answer' => 'Puedes escribir en cualquiera de los idiomas admitidos (húngaro, inglés, alemán, francés, español), y el correo sobre la respuesta también te lo enviamos en tu idioma.',
            ],
            'error-page' => [
                'question' => 'Me ha aparecido una página «Se ha producido un error interno del servidor». ¿Qué hago?',
                'answer' => 'Recibimos un aviso del error automáticamente. Vuelve a intentarlo más tarde. Si quieres que te avisemos cuando esté corregido, pulsa el botón <strong>«Avisarme cuando se corrija este error»</strong> en la página de error. Puedes seguir tus suscripciones y el estado de los errores («Corrección en curso», «Error corregido») en la página <strong>«Mis notificaciones de errores»</strong>, a la que llegas haciendo clic en tu nombre.',
            ],
            'complaint' => [
                'question' => '¿Cómo presento una queja?',
                'answer' => 'Describe tu queja con detalle en la página <strong>«Reportar un problema»</strong> (en la categoría más adecuada) y te responderemos. Puedes seguir tus quejas en la página <strong>«Mis comentarios/quejas»</strong>. Los datos de contacto del proveedor están en la página <strong>«Aviso legal»</strong>.',
            ],
        ],
    ],
];

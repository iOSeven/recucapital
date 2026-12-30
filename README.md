# Recucapital

Aplicación web de gestión de cartera construida con Laravel. Incluye el envío de mensajes informativos por WhatsApp Cloud API y un flujo SMS independiente para mensajes de cobranza.

## Funcionalidades de WhatsApp

- Alta, consulta, edición y baja de contactos.
- Registro del consentimiento y su origen; solo los contactos con consentimiento vigente aparecen como destinatarios.
- Selección de hasta 100 destinatarios por lote.
- Tabla de destinatarios con búsqueda, paginación y filtros por elegibilidad, consentimiento, mensajes recientes, historial de envíos y trabajos en cola.
- Importación masiva de contactos desde Excel o CSV con nombre, teléfono, monto y descuento; todas las columnas se manejan como texto y el descuento usa formato de porcentaje (por ejemplo, `60%`).
- Periodo configurable para evitar repetir mensajes. El valor predeterminado es 7 días.
- Historial por destinatario. La fecha del último envío se registra cuando la API acepta el mensaje.
- Envío en segundo plano a través de la cola de Laravel.
- Módulo **Cobranza inteligente** con envíos SMS mediante Twilio, plantillas guardadas separadas por canal y administración de etiquetas del resumen financiero SMS.
- Consentimiento, bajas y periodo de repetición gestionados de forma independiente para WhatsApp y SMS.

## Requisitos

- PHP 8.3 o posterior y Composer.
- Node.js y npm para compilar los recursos de la interfaz.
- MySQL o SQLite configurado en `.env`.
- Una cuenta de Meta y una cuenta de WhatsApp Business Platform para habilitar envíos reales.
- Una cuenta de Twilio y un remitente o Messaging Service compatible con México para SMS.

## Instalación y ejecución local

1. Instala dependencias y prepara el entorno:

   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   npm install
   npm run build
   ```

2. Configura la conexión a la base de datos en `.env` y ejecuta las migraciones:

   ```bash
   php artisan migrate
   ```

3. En una terminal, inicia el servidor:

   ```bash
   php artisan serve
   ```

4. En otra terminal, inicia el trabajador de la cola para procesar los mensajes:

   ```bash
   php artisan queue:work
   ```

Por defecto, Laravel publica el sitio local en `http://127.0.0.1:8000`. Los mensajes no se procesan mientras no haya un trabajador de cola en ejecución.

## Cuenta local de pruebas

La cuenta siguiente es únicamente para desarrollo local y pruebas; no se crea en producción.

1. En `.env`, configura las variables locales:

   ```env
   TEST_USER_EMAIL=pruebas@pruebas.com
   TEST_USER_PASSWORD=tu_clave_local
   ```

   La contraseña se configura de forma privada en `.env`; no la guardes en este README ni en el repositorio.
2. Crea o actualiza la cuenta con:

   ```bash
   php artisan db:seed --class=UserSeeder
   ```

3. Inicia sesión en `/login` con el correo indicado y la contraseña que configuraste en `.env`.

El seeder es repetible: si el correo ya existe, actualiza esa misma cuenta y su contraseña, sin crear duplicados. En local y testing esta cuenta se crea como administradora. No lo ejecutes con credenciales débiles ni uses esta cuenta en producción.

## Roles, empresas y módulos

Consulta la [guía paso a paso de administración de usuarios, empresas y módulos](./docs/administracion-usuarios-empresas-modulos.md) para promover la primera cuenta, asignar usuarios y activar permisos.

Para publicar cambios en el servidor, consulta la [guía de despliegue por SSH](./docs/despliegue-servidor-ssh.md).

- Los registros nuevos reciben el rol de usuario normal. Para promover de forma explícita una cuenta existente, primero créala desde el portal y luego ejecuta en el servidor:

  ```bash
  php artisan users:make-admin correo@tu-dominio.com
  ```

  El comando solo modifica usuarios existentes y no cambia contraseñas. Protege el acceso al servidor y no promociones cuentas que no controles.
- El administrador conserva acceso a todas las empresas (activas o inactivas), módulos y funciones administrativas sin depender de asignaciones.
- En **Administración → Empresas** (`/admin/companies`) crea, edita, desactiva o elimina empresas sin datos asociados. En **Administración → Usuarios y empresas** (`/admin/users`) administra cuentas, roles, empresas asignadas y módulos autorizados por usuario.
- En **Administración → Módulos y permisos** (`/admin/modules`) habilita por empresa los módulos contratados y permite o restringe el CRUD de cada módulo. Los módulos nuevos deben registrarse en el catálogo `modules` mediante una migración para aparecer en estos controles.
- Un usuario normal solo puede acceder a empresas que tenga asignadas y que estén activas. Además, el módulo debe estar habilitado tanto para esa empresa como para ese usuario. El permiso CRUD se configura en el módulo de la empresa; desactivarlo restringe las operaciones de administración, pero puede conservar la consulta o el envío. Los módulos nuevos reciben denegación por defecto para usuarios normales.
- Los contactos que existían antes de la migración quedan sin empresa asignada para evitar atribuirlos a una cartera equivocada. Un administrador puede filtrarlos como **Sin empresa** y asignarlos desde su ficha. Los nuevos contactos e importaciones quedan asociados a la empresa seleccionada; el mismo teléfono puede pertenecer a carteras distintas.

## Crear una cuenta de WhatsApp Business Platform

La integración de este proyecto utiliza **WhatsApp Business Platform Cloud API**. No utiliza automatización de WhatsApp Web ni la aplicación móvil para enviar mensajes.

1. Crea o utiliza una cuenta de Meta Business en [Meta Business Suite](https://business.facebook.com/). Completa los datos de la empresa y la verificación empresarial si Meta la solicita para las funciones que necesitas.
2. Crea una cuenta de desarrollador en [Meta for Developers](https://developers.facebook.com/) y registra una aplicación de tipo **Business**.
3. En el panel de la aplicación, agrega el producto **WhatsApp** y vincula o crea una cuenta de WhatsApp Business (WABA).
4. Para probar, comienza con el número de prueba y añade como destinatario un teléfono que controles. Meta puede exigir que el destinatario autorice ese número de prueba.
5. Para producción, registra un número telefónico en la cuenta de WhatsApp Business, verifica el código enviado por SMS o llamada y completa la configuración del nombre para mostrar. Sigue los requisitos que muestre Meta para ese número; no lo mantengas registrado simultáneamente en otra aplicación salvo que Meta habilite oficialmente la coexistencia.
6. Conserva el **Phone Number ID** y la cuenta WABA que aparecen en la sección **WhatsApp → API Setup** de la aplicación. El proyecto necesita el Phone Number ID, no el número de teléfono visible.

Consulta la [guía oficial de inicio de Cloud API](https://developers.facebook.com/docs/whatsapp/cloud-api/get-started) para ver los requisitos y pasos vigentes en Meta.

## Crear el token y configurar la API en el proyecto

1. En **WhatsApp → API Setup**, usa primero el token temporal y el número de prueba para validar la conexión.
2. Para una integración duradera, crea un usuario del sistema desde la configuración de tu negocio en Meta, asígnale la aplicación y los activos de WhatsApp necesarios y genera un token con los permisos requeridos. Para enviar mensajes, normalmente se requiere `whatsapp_business_messaging`; añade `whatsapp_business_management` solo si las operaciones que habilites lo necesitan.
3. Copia el token y el Phone Number ID en el archivo `.env` local del proyecto:

   ```env
   WHATSAPP_ACCESS_TOKEN=token_privado_de_meta
   WHATSAPP_PHONE_NUMBER_ID=id_del_numero
   WHATSAPP_GRAPH_API_VERSION=v25.0
   WHATSAPP_REPEAT_COOLDOWN_DAYS=7
   ```

   Configura el token solo en el `.env` local y no lo publiques. Los nombres e idiomas de plantillas se registran desde el panel.
4. Limpia la configuración en caché y reinicia el trabajador para que Laravel lea los nuevos valores:

   ```bash
   php artisan config:clear
   php artisan queue:restart
   ```

   Si todavía no hay un trabajador ejecutándose, inicia uno con `php artisan queue:work`.
5. Abre el panel, registra contactos con consentimiento verificable y usa primero un número de prueba controlado por ti. La conexión queda configurada cuando el formulario permite agregar el lote a la cola y el historial muestra la aceptación de Meta.

La configuración `WHATSAPP_REPEAT_COOLDOWN_DAYS` debe ser un entero positivo. Después del periodo configurado, el contacto puede volver a seleccionarse si conserva el consentimiento vigente y no tiene otro mensaje pendiente. Para pruebas controladas, el panel permite restablecer el periodo por canal; esto solo borra la marca de último envío de contactos con consentimiento vigente y sin mensajes pendientes, y conserva el historial.

## Reglas y limitaciones de mensajería

- El envío de WhatsApp usa plantillas Utility aprobadas que se registran en **Plantillas Meta**. El portal no crea, aprueba ni sincroniza plantillas con Meta: confirma allí que el nombre, idioma, categoría y estado sean correctos antes de habilitarlas.
- El CRUD admite cuerpos sin variables, variables nombradas o posicionales, y botones URL estáticos. Cada fila identifica la variable que configura (`{{1}}`, `{{2}}` o `{{nombre}}`) junto con su origen: nombre, teléfono, empresa, `monto`, `descuento`, `pago_unico` o texto constante. Los botones URL dinámicos y encabezados multimedia no están incluidos.
- WhatsApp se mantiene para avisos informativos, no para saldos vencidos, descuentos de liquidación ni cobranza. El panel exige consentimiento vigente y confirmación antes de poner contactos en cola.
- El estado **Aceptado por API** significa que Meta aceptó la solicitud; no confirma que el mensaje se haya entregado o leído. Para recibir los estados, configura `WHATSAPP_WEBHOOK_VERIFY_TOKEN` (un valor secreto que eliges) y `WHATSAPP_APP_SECRET` (el secreto de la aplicación de Meta) en `.env`, aplica las migraciones y registra `https://TU-DOMINIO/webhooks/whatsapp` como callback HTTPS con suscripción al campo `messages`. La plataforma valida la firma de Meta y registra los estados `sent`, `delivered`, `read` y `failed`, así como las horas de entrega y lectura. Meta solo envía `read` cuando la lectura está disponible para ese mensaje.
- En **Gestionar contactos** puedes descargar una plantilla Excel y subir archivos `.xlsx`, `.xls` o `.csv` de hasta 10 MB y 5,000 filas. Los encabezados requeridos son `nombre`, `telefono`, `monto` y `descuento`; todas las celdas deben tratarse como texto. El descuento debe incluir el signo de porcentaje y estar entre `0%` y `100%` (por ejemplo, `60%`); el teléfono debe incluir el código de país (E.164). Si el CSV elimina el `+`, conserva los dígitos internacionales para que el sistema lo restaure.
- En **Cobranza inteligente → Administración de mensajes** crea y selecciona mensajes guardados de SMS. Las plantillas de WhatsApp se administran en la opción **Plantillas Meta**; los textos WhatsApp guardados anteriormente en el portal son solo históricos y no se envían.
- Para SMS, `monto` debe ser un decimal de texto sin símbolos ni separadores (por ejemplo `3379.37`) y `descuento` un porcentaje como `15%`. La liquidación se calcula en centavos como `saldo - saldo × porcentaje`; las etiquetas son editables desde Administración de mensajes. Los contactos nuevos requieren consentimiento SMS expreso separado del consentimiento WhatsApp. El botón de restablecimiento SMS solo afecta el periodo de espera SMS; no modifica el estado de WhatsApp ni elimina el historial.
- Para habilitar Twilio, configura en `.env` `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN` y uno de `TWILIO_FROM` o `TWILIO_MESSAGING_SERVICE_SID`. Opcionalmente, define `SMS_REPEAT_COOLDOWN_DAYS` (7 por defecto) y `TWILIO_STATUS_CALLBACK_URL` con la URL pública HTTPS del endpoint `/webhooks/twilio/status`. Reinicia los workers tras modificar `.env`.
- En la consola Twilio, configura el webhook de mensajes entrantes del número o Messaging Service a `https://TU-DOMINIO/webhooks/twilio/inbound` con método POST. Los webhooks se validan mediante la firma de Twilio; para pruebas locales, expón temporalmente el servidor mediante un túnel HTTPS y configura la URL pública exacta. Sin el callback configurado, los SMS se pueden enviar pero no se recibirán estados de entrega.
- Twilio publica tarifas por segmento, y el uso de caracteres acentuados puede aumentar el número de segmentos SMS. Consulta las [tarifas de México](https://www.twilio.com/en-us/sms/pricing/mx) y los [requisitos locales](https://www.twilio.com/en-us/guidelines/mx/sms). Verifica consentimiento, políticas del proveedor y normativa aplicable antes de enviar; la integración no sustituye revisión legal.
- Los contactos nuevos importados quedan sin consentimiento y no pueden enviarse hasta registrar su autorización. Si el teléfono ya existe, la importación solo actualiza nombre, monto y descuento; no altera consentimiento, bajas ni fecha del último envío. Monto y descuento se almacenan para la gestión del contacto y no se agregan automáticamente al mensaje genérico.
- No está implementado el procesamiento automático de palabras de baja por SMS. Una persona operadora debe registrar las bajas en el directorio.
- Asigna los accesos mínimos necesarios, verifica el consentimiento por canal y limita la administración de empresas, módulos y catálogos a usuarios de confianza.
- Cumple las políticas de WhatsApp y la legislación aplicable sobre consentimiento, privacidad y comunicaciones.

## Pruebas

Ejecuta la suite del proyecto con:

```bash
php artisan test
```

## Documentación

- [Documentación de WhatsApp Cloud API](https://developers.facebook.com/docs/whatsapp/cloud-api/)
- [Documentación de Laravel](https://laravel.com/docs)
- [Documentación de Twilio SMS](https://www.twilio.com/docs/messaging)

## Licencia

Este proyecto utiliza la licencia MIT.

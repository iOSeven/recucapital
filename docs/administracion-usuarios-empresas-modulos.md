# Guía de usuarios, empresas y módulos

Esta guía explica cómo preparar el acceso administrativo, asignar usuarios normales a empresas y habilitar los módulos disponibles para cada empresa.

## Cómo funciona el acceso

Para que un usuario normal entre a una funcionalidad deben cumplirse todas estas condiciones:

1. El usuario tiene asignada la empresa y esta está activa.
2. El módulo está habilitado para esa empresa.
3. El módulo está autorizado en la cuenta del usuario.

El permiso para administrar el CRUD del módulo se configura por empresa. Si se desactiva, el usuario puede conservar el acceso de consulta o envío, pero no podrá administrar sus registros. Los administradores tienen acceso a todas las empresas (activas o inactivas), módulos y funciones administrativas, independientemente de estas opciones.

Los módulos incluidos son:

| Módulo | Funcionalidad |
| --- | --- |
| `portfolio` | Cartera / Personas |
| `whatsapp` | Contactos, plantillas y envío informativo de WhatsApp |
| `sms` | Envío SMS de Cobranza inteligente y administración de mensajes |

## 1. Preparar la aplicación y la base de datos

Ejecuta los comandos desde la raíz del proyecto y en el mismo entorno/base de datos que usa el sitio:

```bash
php artisan migrate --force
php artisan migrate:status
```

En el resultado de `migrate:status`, confirma que aparezcan como `Ran` las migraciones `2026_12_29_000001_add_roles_company_modules_and_contact_companies` y `2026_12_29_000002_add_user_module_access`.

Haz un respaldo de la base de datos antes de migrar producción. No uses `migrate:fresh`: ese comando elimina las tablas y los datos.

Las migraciones registran el catálogo de módulos y crean la estructura de roles, asignaciones y permisos por empresa y usuario. **No convierten automáticamente a una cuenta existente en administradora.**

## 2. Crear o identificar la primera cuenta administradora

1. Confirma que la cuenta que será administradora ya exista. Puedes registrarla en `/register` o usar una cuenta existente.
2. Los registros nuevos comienzan como usuarios normales. El formulario público no permite elegir el rol de administrador.
   Si la persona inicia sesión antes de que se le asigne una empresa, no podrá abrir los módulos; esto es esperado hasta completar la promoción o asignación.
3. Desde la terminal del servidor, ejecuta el comando usando exactamente el correo de la cuenta:

   ```bash
   php artisan users:make-admin correo@tu-dominio.com
   ```

4. Confirma que la terminal indique que la cuenta ahora es administradora.
5. Cierra la sesión del portal y vuelve a iniciarla para que la aplicación cargue el rol actualizado.
6. En el menú **Administración**, confirma que puedas abrir **Usuarios y empresas** y **Módulos y permisos**.

El comando solo cambia el rol de una cuenta que ya existe; no crea cuentas, no cambia contraseñas ni asigna empresas. Si muestra que no existe el usuario, verifica que escribiste bien el correo y que el comando se ejecutó contra la misma base de datos a la que accede el portal. La implementación está en [`MakeUserAdmin`](../app/Console/Commands/MakeUserAdmin.php).

> **Seguridad:** ejecuta el comando únicamente para una cuenta que controles. No compartas el acceso al servidor ni uses el seeder de pruebas para crear administradores en producción.

## 3. Crear y administrar empresas

1. Abre **Administración → Empresas** (`/admin/companies`).
2. Pulsa **Crear empresa** y captura nombre, ID de despacho, usuario y contraseña de API, URL de autenticación y URL de cartera/personal.
3. Deja marcada **Empresa activa y disponible para usuarios asignados** si los usuarios normales deben poder seleccionarla.
4. Guarda la empresa y confirma que aparece en la lista.
5. Para modificarla, pulsa **Editar**. La contraseña no se muestra; déjala vacía para conservarla. El token de API se renueva automáticamente y se invalida al cambiar usuario, contraseña o URL de autenticación.

Desactivar una empresa impide que los usuarios normales la seleccionen o la usen; no borra sus datos. El administrador conserva acceso. El formulario no muestra secretos almacenados.

La eliminación solo se permite si la empresa no tiene cartera, contactos, mensajes, plantillas, ajustes ni historial de sincronización. Si tiene datos asociados, el portal rechaza la eliminación para conservar el historial; desactívala en su lugar.

## 4. Habilitar los módulos para una empresa

1. Inicia sesión como administrador.
2. Abre **Administración → Módulos y permisos** (`/admin/modules`).
3. En **Empresa cliente**, selecciona la empresa a configurar.
4. Para cada módulo contratado, marca **Disponible para usuarios de esta empresa**.
5. Si los usuarios asignados a esa empresa también deben administrar los registros del módulo, marca **Permitir a usuarios normales usar el CRUD del módulo**.
6. Pulsa **Guardar permisos**.
7. Comprueba el aviso de confirmación y revisa de nuevo las opciones de esa empresa.

Desmarcar **Disponible** bloquea el módulo para usuarios normales. El permiso CRUD no puede habilitarse si el módulo está desactivado. Al guardar el formulario, las opciones desmarcadas se guardan como desactivadas.

El acceso de administrador no depende de estas casillas. El permiso CRUD de `portfolio` controla la sincronización de cartera; los permisos CRUD de WhatsApp y SMS controlan sus operaciones de administración de contactos, plantillas y mensajes.

## 5. Crear y administrar usuarios

1. Abre **Administración → Usuarios y empresas** (`/admin/users`).
2. Pulsa **Crear usuario** para registrar una cuenta desde el panel, o localiza una cuenta existente para editarla.
3. Captura o revisa nombre, correo, rol y contraseña. Al editar, deja la contraseña vacía para conservarla.
4. En **Empresas asignadas**, marca todas las empresas a las que puede acceder el usuario. Puede pertenecer a varias; las empresas inactivas no estarán disponibles hasta reactivarlas.
5. En **Módulos autorizados para este usuario**, marca cada módulo que puede usar.
6. Pulsa **Guardar usuario y accesos** y confirma el aviso de éxito.
7. Para modificar una cuenta, pulsa **Editar usuario** en la lista. Para eliminarla, usa **Eliminar** y confirma.

Un administrador puede crear, editar, promover, degradar y eliminar cuentas. El portal impide eliminar o degradar al último administrador y no permite que este elimine la cuenta con la que inició sesión. El primer administrador debe promoverse desde la terminal, porque antes de esa promoción nadie puede abrir estos paneles.

Los administradores aparecen identificados en la lista y tienen acceso global aunque no tengan empresas o módulos marcados. Las asignaciones guardadas para una cuenta administradora solo se aplicarán si posteriormente se cambia su rol a usuario normal.

## 6. Confirmar el acceso de un usuario normal

1. Verifica que el usuario tenga asignada una empresa activa.
2. Verifica que el módulo esté habilitado para esa empresa en **Módulos y permisos**.
3. Verifica que el módulo esté autorizado para la cuenta en **Usuarios y empresas**.
4. Cierra la sesión administrativa e inicia sesión con la cuenta del usuario normal.
5. Usa el selector **Empresa** de la barra superior para cambiar entre las empresas asignadas.
6. Confirma que el menú muestre únicamente los módulos autorizados para esa cuenta y habilitados para la empresa.
7. Si la empresa permite el CRUD, confirma que pueda administrar los registros del módulo. Si no, las opciones administrativas no aparecerán y las rutas de escritura serán rechazadas.

Los cambios de permisos aplican a las siguientes solicitudes del portal; si una pestaña ya estaba abierta, recárgala. Un usuario sin empresas asignadas verá un error de acceso hasta que el administrador lo asigne.

## 7. Asignar a una empresa los contactos existentes

Los contactos que ya existían al aplicar la migración quedan con **Sin empresa asignada**; no se les asigna una cartera automáticamente para evitar mezclar datos.

1. Como administrador, abre **Contactos** en el módulo WhatsApp.
2. En **Filtrar por empresa**, selecciona **Sin empresa asignada**.
3. Edita cada contacto que corresponda.
4. Selecciona la **Empresa de la cartera** correcta y guarda.
5. Repite para los contactos restantes.

También puedes importar contactos nuevos desde la pantalla de contactos seleccionando primero la empresa. El teléfono es único dentro de cada empresa, por lo que un mismo número puede existir en carteras distintas.

## 8. Cambiar o revocar permisos

- Para suspender el módulo de una empresa, desmarca **Disponible para usuarios de esta empresa** y guarda.
- Para mantener el módulo activo, pero quitar la administración, deja marcada la disponibilidad y desmarca el permiso CRUD.
- Para quitar a un usuario de una empresa, edita su cuenta y desmarca esa empresa.
- Para quitarle un módulo a un usuario, edita su cuenta y desmarca ese módulo.
- Para suspender una empresa, edítala y desmarca **Empresa activa y disponible para usuarios asignados**.
- Para verificar la configuración, vuelve a seleccionar la empresa en **Módulos y permisos**. Los permisos se guardan por empresa y no cambian los de las demás.

Los administradores conservan acceso aun cuando se desactiva un módulo. Por eso, quitar un módulo a usuarios normales no es una forma de bloquearlo a los administradores.

## Diagnóstico rápido

| Síntoma | Qué revisar |
| --- | --- |
| `No existe un usuario con ese correo` al promover | Registra primero la cuenta y vuelve a ejecutar el comando con el correo exacto. |
| El usuario normal no puede abrir módulos | Asígnale una empresa activa y habilita el módulo tanto para la empresa como para la cuenta. |
| El usuario puede consultar o enviar, pero no administrar | Activa el permiso CRUD de ese módulo para la empresa. |
| No aparecen empresas en los paneles | Créala desde **Administración → Empresas** y vuelve a cargar la página. |
| Un contacto aparece como `Sin empresa` | Asígnalo desde su ficha o impórtalo seleccionando una empresa. |
| No se puede eliminar una empresa | Tiene datos asociados; desactívala para conservarlos. |
| El cambio parece no haberse aplicado | Guarda el formulario, comprueba el aviso y recarga la sesión del usuario afectado. |
| La migración aparece como `Pending` | Confirma que el comando se ejecutó en el entorno y base de datos correctos; después ejecuta `php artisan migrate --force`. |

## Cuenta de pruebas local

`UserSeeder` está limitado a los entornos `local` y `testing`; crea o actualiza la cuenta configurada en `TEST_USER_EMAIL` y `TEST_USER_PASSWORD` y la deja como administradora. No ejecutes este seeder en producción ni guardes la contraseña en el repositorio.

Para más contexto de la aplicación, consulta el [README](../README.md). Las migraciones están en [`2026_12_29_000001_add_roles_company_modules_and_contact_companies.php`](../database/migrations/2026_12_29_000001_add_roles_company_modules_and_contact_companies.php) y [`2026_12_29_000002_add_user_module_access.php`](../database/migrations/2026_12_29_000002_add_user_module_access.php).

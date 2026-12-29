# Despliegue de Recucapital en servidor

Guía para publicar cambios desde la rama `main` en el servidor de producción. Ejecuta los comandos desde la raíz del proyecto, donde existen `artisan`, `composer.json` y `package.json`.

> **Credenciales:** no guardes contraseñas, tokens ni el contenido de `.env` en este archivo, en Git o en mensajes. Las credenciales compartidas durante la preparación de esta guía deben rotarse. Configura los nuevos valores de forma privada en el panel del hosting o en el `.env` existente del servidor; no reemplaces ese archivo al desplegar.

## 1. Preparar los cambios localmente

Antes de publicar:

1. Confirma que los cambios estén probados y que los archivos `composer.json` y `composer.lock` correspondan a la misma versión.
2. Instala las dependencias de Node de forma reproducible y **siempre compila los recursos**:

   ```bash
   npm ci
   npm run build
   ```

3. Revisa `git status --short`. Si la compilación modificó archivos de `public/build`, inclúyelos en la publicación junto con los cambios de código.
4. Publica los cambios en `main` según el flujo habitual del repositorio.

El comando es `npm run build` (no `rpm run build`). El proyecto versiona `public/build`; por ello, no descartes cambios generados sin revisarlos.

## 2. Conectarse por SSH

Desde una terminal local:

```bash
ssh -p 65002 u787861754@89.116.192.105
```

Autentícate con la llave o el método configurado por el hosting. No escribas contraseñas en comandos ni las guardes en el historial de la terminal.

Ya en el servidor, confirma que estás en la raíz del proyecto:

```bash
pwd
test -f artisan && test -f composer.json && echo "Raíz del proyecto confirmada"
```

Si el archivo `artisan` no existe en el directorio actual, entra al directorio correcto antes de continuar.

## 3. Revisar el servidor y actualizar el código

Antes de actualizar, comprueba si hay cambios locales:

```bash
git status --short
git branch --show-current
```

Si hay cambios locales en archivos versionados, inspecciónalos antes de continuar. No uses `git reset --hard`, `git checkout` ni restaures `composer.lock` a ciegas. Conserva el `.env` de producción.

Antes de iniciar la actualización, activa el modo mantenimiento para evitar que los usuarios operen mientras se publica el cambio:

```bash
php artisan down
```

Actualiza desde la rama publicada:

```bash
git pull origin main
```

El `composer.lock` del proyecto está resuelto para PHP 8.3. No ejecutes `composer update` en producción.

## 4. Instalar dependencias de PHP

En este servidor, Composer no puede usar `proc_open` para lanzar sus scripts. El procedimiento que funcionó fue omitir los scripts automáticos y ejecutar el descubrimiento de Laravel directamente:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-scripts
php artisan package:discover --ansi
```

Si el proveedor habilita `proc_open` para PHP CLI, puedes usar el flujo normal:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
```

No combines ambos flujos sin necesidad. Si `package:discover` falla, detén el despliegue y solicita al proveedor que habilite `proc_open` para PHP CLI.

## 5. Compilar los recursos del frontend

Ejecuta siempre la compilación en cada despliegue:

```bash
npm ci
npm run build
```

Comprueba que Vite generó el manifiesto:

```bash
test -f public/build/manifest.json && echo "Build de frontend listo"
```

Si Node.js o npm no están disponibles en el servidor, ejecuta `npm ci` y `npm run build` localmente, publica también los cambios generados en `public/build` y confirma que `public/build/manifest.json` esté en el servidor.

## 6. Aplicar migraciones y habilitar al administrador

Antes de migrar producción, confirma que la conexión apunta a la base correcta y que existe un respaldo reciente. No compartas los valores de conexión.

Consulta el estado y aplica las migraciones:

```bash
php artisan migrate:status
php artisan migrate --force
php artisan migrate:status
```

Confirma que las migraciones pendientes ahora aparezcan como `Ran`. Nunca uses `php artisan migrate:fresh` en producción: elimina tablas y datos.

Promueve la cuenta administradora existente:

```bash
php artisan users:make-admin pruebas@pruebas.com
```

El comando requiere que la cuenta ya exista y no cambia su contraseña. Ejecútalo contra la misma base de datos utilizada por el portal.

## 7. Actualizar cachés, reiniciar colas y reabrir el sitio

Después de aplicar los cambios y las migraciones, limpia las cachés anteriores y genera las cachés de producción:

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Reinicia los trabajadores de cola para que carguen el código nuevo y, cuando los pasos anteriores terminen correctamente, desactiva el modo mantenimiento:

```bash
php artisan queue:restart
php artisan up
```

Si algún paso falla, corrige o revierte el problema antes de ejecutar `php artisan up`; así evitas reabrir una versión incompleta.

Después, inicia sesión en el portal y verifica:

- Que las páginas carguen correctamente y los estilos/scripts estén presentes.
- Que el administrador pueda abrir los paneles de administración.
- Que las empresas, usuarios y módulos esperados estén disponibles.
- Que `migrate:status` muestre aplicadas las migraciones del despliegue.

## 8. Datos de conexión y manejo de secretos

Usa estos identificadores únicamente para configurar el servidor; introduce las contraseñas en el gestor privado del hosting o en el `.env` existente, nunca en este documento:

```dotenv
DB_HOST=<host indicado por el proveedor>
DB_DATABASE=u787861754_recucapital
DB_USERNAME=u787861754_recucapital
DB_PASSWORD=<configurar privadamente>
```

No supongas que una etiqueta o nombre de base de datos es también el valor de `DB_HOST`; confírmalo en el panel del proveedor. Las credenciales de Axiora y otros servicios deben configurarse en el lugar correspondiente de la aplicación y mantenerse privadas.

## Solución de problemas

| Mensaje o síntoma | Acción |
| --- | --- |
| Composer falla con `The Process class relies on proc_open` | Usa `composer install ... --no-scripts` y después `php artisan package:discover --ansi`, como en la sección 4. Solicita al proveedor habilitar `proc_open` para PHP CLI. |
| `composer install` indica que no hay nada que instalar | Puede ser normal si las dependencias ya se instalaron. Ejecuta `php artisan package:discover --ansi` y continúa con los demás pasos. |
| Migración con error de conexión | Confirma de forma privada `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`, y que Artisan use el `.env` de producción correcto. No pegues secretos en tickets o chats. |
| El sitio no refleja estilos o scripts nuevos | Ejecuta `npm run build` y verifica `public/build/manifest.json`. |
| `git pull` se detiene por cambios locales | Inspecciona `git status --short` y `git diff` antes de decidir cómo conservarlos. No descartes archivos de producción automáticamente. |


# Recuperar al administrador de plataforma

Úsalo cuando nadie pueda entrar como administrador de plataforma: contraseña olvidada, cuenta desactivada o acceso comprometido. No existe una vía por la web. La decisión está en el [ADR 0004](../adr/0004-estados-roles-y-administracion.md).

> Quien controla la consola del servidor puede tomar esta cuenta. Limita ese acceso y mantén al menos dos administradores de plataforma.

> **Pendiente:** la pantalla que abre el enlace se añade en [sentinel-fe#43](https://github.com/overdevop/sentinel-fe/issues/43). Hasta entonces, la API ya acepta el enlace, pero no hay una página para usarlo.

## Antes de empezar

- Confirma la identidad de quien recuperará el acceso por un medio distinto del correo afectado.
- Hazlo en una terminal que no se grabe ni se comparta: el enlace permite definir la contraseña.
- La persona debe estar disponible: el enlace vence en 15 minutos.

## Procedimiento

1. En el servidor, ejecuta el comando e indica el correo de la cuenta:

   ```bash
   docker compose exec api php artisan sentinel:recover-platform-admin
   ```

2. Revisa la cuenta que muestra y confirma. Desde ese momento, su contraseña y sus sesiones dejan de servir, y la cuenta queda activa.
3. Abre el enlace en el navegador y define una contraseña nueva, de entre 15 y 128 caracteres.
4. Inicia sesión con la contraseña nueva.
5. Limpia la terminal.

## Qué hace el comando

- Solo acepta a un administrador de plataforma que ya existe. No crea cuentas ni promueve a otras personas.
- Exige una terminal interactiva y una confirmación. Sin ellas no cambia nada.
- Muestra el enlace una sola vez. La base de datos solo guarda su hash.
- Queda auditado como `platform_administrator.recovered`, con la consola como actor. Si la cuenta estaba desactivada, también como `user.status_changed`. El uso del enlace queda como `user.activated`.
- Si no se puede auditar, no se aplica ningún cambio.
- Nadie puede reemplazar este enlace por uno de alta desde la web, tampoco cuando ya venció. Solo sirve repetir el comando.

## Si algo falla

| Situación | Qué hacer |
|---|---|
| El enlace venció o se perdió | Ejecuta el comando otra vez. El enlace anterior deja de servir |
| "Ningún administrador de plataforma tiene ese correo" | Revisa el correo. El comando no convierte a otra cuenta en administrador |
| El enlace no sirve aunque no venció | La cuenta cambió después de emitirlo, por ejemplo porque se desactivó. Ejecuta el comando otra vez |
| El enlace abre otra dirección | Corrige `APP_URL` en `.env`, reinicia y ejecuta el comando otra vez |
| La recuperación no la pidió nadie | Trátala como un incidente: alguien tuvo acceso a la consola |

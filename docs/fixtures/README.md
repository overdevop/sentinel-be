# Fixtures del contrato

Datos ficticios compartidos por backend y frontend. Cada archivo es un ejemplo de OpenAPI: `summary` lo describe y `value` contiene el cuerpo exacto de la solicitud o la respuesta.

`openapi.yaml` los referencia directamente, por lo que un ejemplo que no cumpla su esquema hace fallar la validación:

```bash
npx @redocly/cli@2.99.0 lint docs/openapi.yaml
```

- El prefijo `error-` corresponde a errores y `request-` a solicitudes.
- Los correos usan `example.com`. Los tokens y las contraseñas no son válidos en ningún entorno.
- Las pruebas con estos datos no sustituyen la validación contra la API real.

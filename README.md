# Restaurante los Araucos — Backend (microservicios)

Backend del sistema de reservas de mesas y pedidos del restaurante **Restaurante los Araucos**, construido con PHP 8, Slim 4 y Eloquent. La API expone sus operaciones en JSON y autentica las solicitudes con tokens Bearer firmados.

## Microservicios

| Servicio | Puerto | Base de datos | Responsabilidad |
|---|---:|---|---|
| `ms-auth` | 8101 | `losaraucos_auth` | Login, logout y validación de tokens |
| `ms-reservas` | 8102 | `losaraucos_reservas` | Mesas, reservas y disponibilidad |
| `ms-productos` | 8103 | `losaraucos_productos` | Categorías y productos del menú |
| `ms-pedidos` | 8104 | `losaraucos_pedidos` | Pedidos y sus detalles |

Cada servicio conserva su propia base de datos y su estructura Slim/Eloquent (`app/Config`, `Controllers`, `Models`, `Middleware`, `Routes`, `Support`, `public`, `database` y `scripts`). No hay lecturas ni escrituras entre bases y los microservicios no se llaman entre sí; el frontend, mantenido en otro repositorio, coordina las operaciones.

## Requisitos

- PHP 8.1 o superior con las extensiones `mbstring` y `pdo_mysql`.
- Composer.
- MySQL/MariaDB disponible en `127.0.0.1:3306`.

## Puesta en marcha

Instale las dependencias de cada servicio:

```powershell
cd ms-auth; composer install; cd ..
cd ms-reservas; composer install; cd ..
cd ms-productos; composer install; cd ..
cd ms-pedidos; composer install; cd ..
```

Luego prepare las bases de datos y levante los cuatro servicios:

```powershell
.\iniciar_servicios.ps1
```

Configure en los cuatro archivos `.env` el mismo `TOKEN_SECRET`, generado aleatoriamente y de al menos 32 caracteres. No use una clave de producción en el repositorio. El script crea cada `.env` a partir de `.env.example`, aplica el SQL de cada base cuando sea necesario y abre una ventana por servicio. Para detener un servicio, cierre su ventana.

## Autenticación

`/salud` es público. Todos los endpoints de negocio requieren el token emitido por `ms-auth`:

```http
Authorization: Bearer <token>
```

Inicio de sesión:

```http
POST http://127.0.0.1:8101/auth/login
Content-Type: application/json

{
  "usuario": "admin",
  "contrasena": "admin123"
}
```

El login también acepta el correo del usuario. La respuesta incluye `data.token` y los datos públicos del usuario.

Usuarios iniciales:

| Usuario | Contraseña | Rol |
|---|---|---|
| `admin` | `admin123` | administrador |
| `empleado` | `empleado123` | empleado |

Las contraseñas se almacenan en texto plano en la base de datos, según el esquema del ejercicio.

El token se firma con HMAC-SHA256 usando `TOKEN_SECRET`, expira en ocho horas y se almacena en `ms-auth` únicamente su identificador de sesión. Cada microservicio valida localmente la firma y mantiene una lista de revocación en su propia base. El token incluye solo los datos públicos del usuario.

```http
POST http://127.0.0.1:8101/auth/logout
Authorization: Bearer <token>
```

Ese endpoint revoca la sesión en `ms-auth`. Como las bases están aisladas, el frontend también debe llamar `POST /sesion/logout` en `ms-reservas`, `ms-productos` y `ms-pedidos`; los cierres locales son idempotentes para permitir reintentos. Si alguno falla, el frontend debe informar que el cierre global quedó incompleto y reintentar. Antes de iniciar una sesión nueva para reemplazar un token, el coordinador debe revocar el token anterior localmente en los servicios de negocio. Todos los `.env` deben compartir exactamente la misma clave.

`ms-pedidos` no puede consultar las mesas ni el catálogo. Antes de crear un pedido, el frontend obtiene instantáneas firmadas de `GET /mesas/{id}/snapshot-pedido` y `GET /productos/{id}/snapshot-pedido` y envía esos tokens a `ms-pedidos`. Las instantáneas expiran en 60 segundos; pedidos verifica las firmas y calcula los totales sin acceso a las otras bases.

## Contrato de respuesta

Las respuestas JSON siguen esta estructura:

```json
{
  "ok": true,
  "mensaje": "Mensaje descriptivo.",
  "data": {}
}
```

Los errores conservan la misma forma, cambian `ok` a `false` y pueden incluir detalles de validación en `data`.

## Pruebas

Con los cuatro servicios activos:

```powershell
.\tests\PruebasAutenticacion.ps1
```

La prueba verifica login por usuario y correo, credenciales inválidas, validación del token, protección de lecturas y mutaciones, esquemas Bearer incorrectos, identificación del usuario en `/sesion`, logout y revocación del token.

La prueba integral crea bases temporales, ejecuta el CRUD de mesas, reservas, categorías, productos y pedidos, y elimina todo al finalizar:

```powershell
.\tests\PruebasIntegracionBackend.ps1
```

La prueba de extremo a extremo reproduce las operaciones que ejecuta el frontend contra los cuatro microservicios, comprueba la forma exacta de cada respuesta y verifica que todas las rutas que consume el frontend existan en el backend:

```powershell
.\tests\PruebasE2EFrontend.ps1
```

Levanta los servicios en los puertos `18101`-`18104` sobre bases de datos temporales, por lo que no interfiere con los servicios de `8101`-`8104`. El detalle de los casos está en [`docs/QA_E2E.md`](docs/QA_E2E.md).

Las solicitudes de ejemplo están en [`endpoints.http`](endpoints.http). Después del login, copie el token devuelto en la variable `@token`.

## Documentación

- [`docs/ENDPOINTS.md`](docs/ENDPOINTS.md): contrato de los endpoints, cuerpos, filtros y errores.
- [`docs/QA_E2E.md`](docs/QA_E2E.md): matriz de las pruebas de extremo a extremo y su relación con las pantallas del frontend.
- [`endpoints.http`](endpoints.http): ejemplos ejecutables de todas las operaciones.

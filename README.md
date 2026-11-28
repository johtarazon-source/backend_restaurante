# El Cuervo — Backend (microservicios)

Backend del sistema de reservas de mesas y pedidos del restaurante **El Cuervo**, construido con PHP 8, Slim 4 y Eloquent. La API expone sus operaciones en JSON y utiliza un token Bearer simple para autenticar las solicitudes.

## Microservicios

| Servicio | Puerto | Base de datos | Responsabilidad |
|---|---:|---|---|
| `ms-auth` | 8101 | `elcuervo_auth` | Login, logout y validación de tokens |
| `ms-reservas` | 8102 | `elcuervo_reservas` | Mesas, reservas y disponibilidad |
| `ms-productos` | 8103 | `elcuervo_productos` | Categorías y productos del menú |
| `ms-pedidos` | 8104 | `elcuervo_pedidos` | Pedidos y sus detalles |

Cada servicio conserva su propia base de datos. `ms-pedidos` consulta las bases de reservas y productos en modo de solo lectura para validar mesas, precios y disponibilidad. Ningún microservicio llama por HTTP a otro.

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

El script crea cada `.env` a partir de `.env.example`, aplica el SQL de cada base cuando sea necesario y abre una ventana por servicio. Para detener un servicio, cierre su ventana.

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

El token se genera con `random_bytes()`, queda asociado a una sola sesión activa y se revoca al ejecutar:

```http
POST http://127.0.0.1:8101/auth/logout
Authorization: Bearer <token>
```

Cada servicio protegido consulta `elcuervo_auth` para comprobar que el token exista, que la sesión esté activa y que el usuario siga activo. Un token ausente o inválido produce `401`; si la base de autenticación no está disponible, produce `503`.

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

La prueba verifica login, credenciales inválidas, validación del token, protección de los CRUD, identificación del usuario en `/sesion`, logout y revocación del token.

Las solicitudes de ejemplo están en [`endpoints.http`](endpoints.http). Después del login, copie el token devuelto en la variable `@token`.

## Documentación

- [`endpoints.http`](endpoints.http): ejemplos de todas las operaciones principales.

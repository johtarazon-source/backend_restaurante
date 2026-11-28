# Contrato de endpoints — El Cuervo

Este documento describe la API REST de los cuatro microservicios de El Cuervo. Las solicitudes usan JSON y las fechas de ejemplo se expresan en `America/Bogota`.

## Bases de las APIs

| Servicio | Base URL | Base de datos propia |
|---|---|---|
| `ms-auth` | `http://127.0.0.1:8101` | `elcuervo_auth` |
| `ms-reservas` | `http://127.0.0.1:8102` | `elcuervo_reservas` |
| `ms-productos` | `http://127.0.0.1:8103` | `elcuervo_productos` |
| `ms-pedidos` | `http://127.0.0.1:8104` | `elcuervo_pedidos` |

## Autenticación

Solo son públicos:

- `GET /salud` en los cuatro servicios.
- `POST /auth/login` en `ms-auth`.

Todos los demás endpoints requieren el token emitido por `ms-auth`:

```http
Authorization: Bearer <token>
```

El token es una cadena aleatoria, se almacena directamente en `usuarios.token` y se compara en texto plano. No se aplica hash ni cifrado. Un nuevo login para el mismo usuario reemplaza su token anterior. El logout elimina el token y desactiva la sesión.

Las respuestas `401` incluyen:

```http
WWW-Authenticate: Bearer realm="El Cuervo"
```

## Formato de las respuestas

Respuesta exitosa:

```json
{
  "ok": true,
  "mensaje": "Operación completada.",
  "data": {}
}
```

Respuesta de error:

```json
{
  "ok": false,
  "mensaje": "La descripción es obligatoria.",
  "data": {
    "descripcion": "La descripción es obligatoria."
  }
}
```

`data` contiene el recurso, una lista de recursos o `null`. En errores de validación contiene un objeto con mensajes por campo.

## Códigos HTTP

| Código | Significado |
|---:|---|
| `200` | Consulta o actualización correcta. |
| `201` | Recurso creado. |
| `400` | JSON o cuerpo de la solicitud inválido. |
| `401` | Token ausente, inválido o revocado. |
| `404` | Recurso inexistente. |
| `405` | Método no permitido. |
| `409` | Conflicto con el estado actual o duplicado. |
| `422` | Datos que no superan las validaciones. |
| `500` | Error interno; el detalle se registra sin exponer SQL ni tokens. |
| `503` | Base de datos o servicio no disponible. |

---

## `ms-auth` — puerto 8101

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/salud` | Público | Comprueba el estado del servicio. |
| `POST` | `/auth/login` | Público | Inicia sesión con usuario o correo. |
| `GET` | `/auth/validar` | Bearer | Valida el token y devuelve el usuario. |
| `POST` | `/auth/logout` | Bearer | Revoca el token y cierra la sesión. |

### `POST /auth/login`

Cuerpo:

```json
{
  "usuario": "admin",
  "contrasena": "admin123"
}
```

`usuario` admite el nombre de usuario o el correo. Respuesta `200`:

```json
{
  "ok": true,
  "mensaje": "Inicio de sesión exitoso.",
  "data": {
    "token": "token-generado-por-el-servicio",
    "usuario": {
      "id": 1,
      "nombre": "Administrador General",
      "correo": "admin@restaurante.com",
      "usuario": "admin",
      "rol": "administrador"
    }
  }
}
```

Las credenciales incorrectas y los usuarios inactivos responden `401`.

### `GET /auth/validar`

Devuelve `data.usuario` con los mismos campos públicos del login. No devuelve el token ni la contraseña.

### `POST /auth/logout`

No necesita cuerpo. Responde `200` con `data: null`. Después de esta operación, el token deja de ser válido en los cuatro servicios.

---

## `ms-reservas` — puerto 8102

### Sesión

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/sesion` | Bearer | Identifica al usuario del token. |

### Mesas

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/mesas` | Bearer | Lista mesas; acepta filtro `estado`. |
| `POST` | `/mesas` | Bearer | Crea una mesa. |
| `GET` | `/mesas/{id}` | Bearer | Consulta una mesa. |
| `PUT` | `/mesas/{id}` | Bearer | Edita número y capacidad. |
| `PATCH` | `/mesas/{id}/estado` | Bearer | Cambia el estado de la mesa. |

Estados válidos: `disponible`, `reservada`, `ocupada`, `fuera_servicio`.

Crear o editar una mesa:

```json
{
  "numero": "MESA-10",
  "capacidad": 6
}
```

`numero` es obligatorio y único. `capacidad` debe estar entre `1` y `100`. Un número duplicado responde `409`.

Cambiar el estado:

```json
{
  "estado": "fuera_servicio"
}
```

Respuesta de una mesa:

```json
{
  "id": 10,
  "numero": "MESA-10",
  "capacidad": 6,
  "estado": "disponible"
}
```

### Mesas disponibles

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/mesas/disponibles` | Bearer | Lista mesas aptas para una fecha, hora y cantidad de personas. |

Parámetros obligatorios:

| Parámetro | Formato |
|---|---|
| `fecha` | `YYYY-MM-DD` |
| `hora` | `HH:MM` o `HH:MM:SS` |
| `cantidad_personas` | Entero entre `1` y `100` |

La fecha y hora no pueden estar en el pasado. La consulta excluye mesas fuera de servicio, mesas con capacidad insuficiente y mesas que se solapan con una reserva pendiente o confirmada. La duración usada para detectar solapamiento es `RESERVA_DURACION_MINUTOS` y vale `120` por defecto.

### Reservas

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/reservas` | Bearer | Lista reservas; acepta `fecha`, `cliente`, `estado`. |
| `POST` | `/reservas` | Bearer | Crea una reserva. |
| `GET` | `/reservas/{id}` | Bearer | Consulta una reserva y su mesa. |
| `PUT` | `/reservas/{id}` | Bearer | Edita una reserva. |
| `PATCH` | `/reservas/{id}/estado` | Bearer | Cambia el estado de la reserva. |

Estados válidos: `pendiente`, `confirmada`, `cancelada`, `finalizada`.

Crear o editar una reserva:

```json
{
  "nombre_cliente": "Ana Torres",
  "telefono_cliente": "3009876543",
  "cantidad_personas": 4,
  "fecha": "YYYY-MM-DD",
  "hora": "19:00:00",
  "observaciones": "Mesa junto a la ventana",
  "mesa_id": 1
}
```

Reglas:

- La fecha y hora deben estar en el futuro.
- La mesa debe existir y no estar fuera de servicio.
- La capacidad de la mesa debe ser suficiente.
- No se admite otra reserva pendiente o confirmada que se solape en el mismo horario.
- La fecha y hora de una reserva cancelada o finalizada pueden reutilizar el mismo horario.

Respuesta:

```json
{
  "id": 20,
  "nombre_cliente": "Ana Torres",
  "telefono_cliente": "3009876543",
  "cantidad_personas": 4,
  "fecha": "YYYY-MM-DD",
  "hora": "19:00:00",
  "observaciones": "Mesa junto a la ventana",
  "estado": "pendiente",
  "mesa_id": 1,
  "mesa": {
    "id": 1,
    "numero": "MESA-1",
    "capacidad": 4,
    "estado": "disponible"
  }
}
```

---

## `ms-productos` — puerto 8103

### Sesión

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/sesion` | Bearer | Identifica al usuario del token. |

### Categorías

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/categorias` | Bearer | Lista categorías y su cantidad de productos. |
| `POST` | `/categorias` | Bearer | Crea una categoría. |
| `GET` | `/categorias/{id}` | Bearer | Consulta una categoría. |
| `PUT` | `/categorias/{id}` | Bearer | Edita una categoría. |
| `DELETE` | `/categorias/{id}` | Bearer | Elimina una categoría sin productos. |

Crear o editar:

```json
{
  "nombre": "Bebidas calientes",
  "descripcion": "Café, té y chocolate"
}
```

`nombre` es obligatorio y único. Una categoría con productos responde `409` al intentar eliminarla.

Respuesta:

```json
{
  "id": 1,
  "nombre": "Bebidas calientes",
  "descripcion": "Café, té y chocolate",
  "productos_count": 3
}
```

### Productos

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/productos` | Bearer | Lista productos; acepta `categoria_id`, `disponible`, `buscar`. |
| `POST` | `/productos` | Bearer | Crea un producto. |
| `GET` | `/productos/{id}` | Bearer | Consulta un producto y su categoría. |
| `PUT` | `/productos/{id}` | Bearer | Edita un producto. |
| `PATCH` | `/productos/{id}/disponibilidad` | Bearer | Cambia la disponibilidad. |
| `DELETE` | `/productos/{id}` | Bearer | Elimina un producto. |

Crear o editar:

```json
{
  "nombre": "Hamburguesa especial",
  "descripcion": "Hamburguesa con queso y papas",
  "precio": 29500.00,
  "disponible": true,
  "categoria_id": 1
}
```

Reglas:

- `nombre` es obligatorio y único.
- `precio` debe ser positivo y tener como máximo dos decimales.
- `categoria_id` debe corresponder a una categoría existente.
- `disponible` acepta `true` o `false` y, al crear, vale `true` por defecto.

Respuesta:

```json
{
  "id": 30,
  "nombre": "Hamburguesa especial",
  "descripcion": "Hamburguesa con queso y papas",
  "precio": "29500.00",
  "disponible": true,
  "categoria_id": 1,
  "categoria": {
    "id": 1,
    "nombre": "Entradas",
    "descripcion": "Productos de entrada",
    "productos_count": 3
  }
}
```

---

## `ms-pedidos` — puerto 8104

### Sesión

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/sesion` | Bearer | Identifica al usuario del token. |

### Pedidos

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| `GET` | `/pedidos` | Bearer | Lista pedidos; acepta `fecha`, `mesa_id`, `estado`. |
| `POST` | `/pedidos` | Bearer | Crea un pedido con sus productos. |
| `GET` | `/pedidos/{id}` | Bearer | Consulta un pedido y sus detalles. |
| `PATCH` | `/pedidos/{id}/estado` | Bearer | Cambia el estado del pedido. |

Estados válidos: `pendiente`, `en_preparacion`, `entregado`, `pagado`, `cancelado`.

Crear un pedido:

```json
{
  "mesa_id": 1,
  "fecha": "YYYY-MM-DD",
  "hora": "20:00:00",
  "items": [
    {
      "producto_id": 1,
      "cantidad": 1
    },
    {
      "producto_id": 2,
      "cantidad": 2
    }
  ]
}
```

Reglas:

- La fecha y hora no pueden estar en el pasado.
- La mesa debe existir y no estar fuera de servicio.
- Cada producto debe existir y estar disponible.
- El pedido requiere al menos un producto y una cantidad entre `1` y `100` por producto.
- `subtotal` y `total` se calculan en el servidor a partir del precio vigente del catálogo.

Respuesta:

```json
{
  "id": 40,
  "mesa_id": 1,
  "fecha": "YYYY-MM-DD",
  "hora": "20:00:00",
  "subtotal": "68500.00",
  "total": "68500.00",
  "estado": "pendiente",
  "detalles": [
    {
      "id": 50,
      "pedido_id": 40,
      "producto_id": 1,
      "nombre_producto": "Hamburguesa especial",
      "cantidad": 1,
      "precio_unitario": "29500.00",
      "subtotal": "29500.00"
    }
  ]
}
```

### Ítems del pedido

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| `POST` | `/pedidos/{id}/items` | Bearer | Agrega un producto o incrementa su cantidad. |
| `PUT` | `/pedidos/{id}/items/{detalleId}` | Bearer | Cambia la cantidad de un ítem. |
| `DELETE` | `/pedidos/{id}/items/{detalleId}` | Bearer | Elimina un ítem. |

Agregar:

```json
{
  "producto_id": 3,
  "cantidad": 1
}
```

Modificar:

```json
{
  "cantidad": 3
}
```

Solo se puede modificar un pedido en estado `pendiente`; en otro caso responde `409`. Después de cada cambio se recalculan `subtotal` y `total`.

---

## CORS

Los servicios aceptan desde el navegador los orígenes configurados en `CORS_ALLOWED_ORIGIN`. El frontend local usa:

```text
http://localhost:8080
```

Las credenciales se transportan únicamente en la cabecera `Authorization`; no se usan cookies ni `credentials: include`.

## Ejemplos ejecutables

El archivo [`endpoints.http`](../endpoints.http) contiene ejemplos de todas las operaciones. También se incluyen las rutas `/sesion` de los tres servicios de negocio.

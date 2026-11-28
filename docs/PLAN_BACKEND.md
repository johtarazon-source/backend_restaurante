# Plan Backend — Restaurante "El Cuervo"

Reglas de trabajo: al menos **un commit por día** en este repositorio (`backend_restaurante`), con el formato `Usuario: [mensaje]` (p. ej. `Johan: [Configuración inicial del proyecto]`). Sin `vendor/`, `composer.lock` ni `.env` en el repo.
El SQL entregado con el ejercicio **no se modifica**.

| Día | Entrega | Estado |
|---|---|---|
| 1 | Estructura de los 4 microservicios, `composer.json`, Config/Support/Middleware comunes (CORS, errores), scripts SQL literales, `/salud`, `iniciar_servicios.ps1`, plan y README | Hecho |
| 2 | **ms-auth**: modelo `Usuario`, login por usuario o correo, logout, `GET /auth/validar`; pruebas con curl | Hecho |
| 3 | Middleware `Auth` (conexión de solo lectura a `elcuervo_auth`) en reservas, productos y pedidos; pruebas de 401 | Hecho |
| 4 | **ms-reservas**: mesas (crear, editar, listar, cambiar estado; sin duplicados; capacidad > 0) | Hecho |
| 5 | **ms-reservas**: reservas (crear, consultar, editar) con validaciones de fecha, mesa fuera de servicio y capacidad | Hecho |
| 6 | **ms-reservas**: doble reserva, filtros (fecha, cliente, estado), cancelar y cambiar estado; pruebas | Hecho |
| 7 | **ms-productos** completo: categorías, CRUD de productos, filtros, validaciones y duplicados | Hecho |
| 8 | **ms-pedidos**: crear pedido, detalles y cálculos; validación de mesa y producto | Hecho |
| 9 | **ms-pedidos**: agregar, modificar y eliminar ítems; cambio de estado; filtros; pruebas | Hecho |
| 10 | Documentación de endpoints (`docs/ENDPOINTS.md`, `endpoints.http`) y pruebas integrales del backend con BD temporal | Hecho |
| 16 | Pruebas de extremo a extremo con el frontend, correcciones y lista de entrega | Pendiente |

## Lista de entrega (Día 16)
- [x] Repo del backend sin `vendor/`, `composer.lock` ni `.env`.
- [x] Documentación de endpoints actualizada en `docs/ENDPOINTS.md`.
- [x] Un commit por día, con el formato `Usuario: [mensaje]`.
- [x] Los microservicios arrancan desde cero con `iniciar_servicios.ps1`.
- [x] Backend solo con Slim + Eloquent.

## Autenticación

`ms-auth` emite un token aleatorio simple y lo almacena en `usuarios.token` junto con `sesion_activa`. El logout elimina el token e invalida la sesión. Reservas, productos y pedidos consultan `elcuervo_auth` mediante cuentas MySQL con permiso `SELECT` sobre la vista `usuarios_sesion`, que excluye la contraseña. Todos sus endpoints de negocio están protegidos; `/salud` permanece público.

Las contraseñas y los tokens se conservan en texto plano, de acuerdo con el esquema y los datos iniciales del ejercicio. No se aplica hash ni cifrado.

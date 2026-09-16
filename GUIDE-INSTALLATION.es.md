# LinkBay: Guía de instalación y uso

Gracias por elegir **LinkBay**, el conector de eBay para PrestaShop.
Esta guía le acompaña de la instalación a la sincronización de existencias y precios.

---

## 1. Presentación

LinkBay **importa sus anuncios de eBay** a PrestaShop y **sincroniza las existencias** en ambos sentidos, de forma continua mediante su cron integrado. También gestiona sus **pedidos de eBay** (cliente, dirección, productos), las **variaciones**, los **impuestos**, los **distintos marketplaces**, un **colchón de stock** y los **precios dinámicos**.

> **No se necesita una cuenta de desarrollador de eBay.** La aplicación de eBay y el servicio de activación los proporciona Beassisted: basta con hacer clic en **«Conectar con eBay»** y autorizar su cuenta de vendedor.

---

## 2. Requisitos

| Elemento | Requisito |
|---|---|
| PrestaShop | 1.7.8 o superior |
| PHP | 7.4 o superior |
| eBay | Una cuenta de **vendedor** activa |

---

## 3. Instalación

1. En el back office: **Módulos → Gestor de módulos**.
2. Haga clic en **«Añadir un módulo»** y suba `linkbay.zip`.
3. Haga clic en **«Instalar»**. El módulo crea sus propias tablas y su menú **LinkBay** (no se modifica ninguna tabla de PrestaShop).

---

## 4. Conexión a eBay

1. Vaya a **LinkBay → Configuración**.
2. Haga clic en **«Conectar con eBay»**.
3. Inicie sesión en su cuenta de **vendedor** de eBay y **autorice** la aplicación.
4. La tienda obtiene sus tokens de acceso automáticamente: no hay ningún código que introducir.

> ⚠️ **Modo mantenimiento**: desactive el modo mantenimiento durante la conexión (**Parámetros de la tienda → General → Mantenimiento → «Activar tienda»**). eBay devuelve el navegador a una URL de la tienda, que la página de mantenimiento bloquea.

> 💬 ¿Necesita ayuda? **contact@beassistnow.com**

---

## 5. Ajustes recomendados

En **LinkBay → Configuración**:

- **Nombre de usuario de eBay**: su identificador de vendedor (p. ej. `bridgefurb`). Se detecta automáticamente a partir de su primer pedido de eBay.
- **Mercados de eBay**: marque el sitio o los sitios de eBay donde vende (Francia, Alemania, Reino Unido…).
- **Regla de impuestos para productos importados**: elija la regla de PrestaShop que se aplicará **a los productos importados**. eBay incluye el IVA; el módulo lo convierte en precio sin impuestos.
  - ⚠️ Si utiliza un **módulo de IVA de terceros**, seleccione **«Sin regla de impuestos»** para evitar conflictos.
- **Categoría PrestaShop por defecto**: la categoría de destino.
- **Colchón de stock**: mantenga un margen de seguridad (p. ej. enviar el 80 % del stock real).
- **Reglas de precio competitivas (precios dinámicos)**: cree sus reglas (p. ej. «si stock > 50, bajar un 5 %; si stock < 5, subir un 10 %»).
- **Modo demo**: desactivado por defecto. Actívelo para probar el módulo con un catálogo simulado, sin cuenta de eBay.

---

## 6. Uso

### Importación automática
El **cron integrado** importa sus anuncios activos y sincroniza las existencias. La frecuencia es configurable (por defecto: 15 min) y no hace falta un cron en el servidor. La primera importación puede tardar varios minutos según el número de productos (más de 2 horas en algunas tiendas con más de 500 productos).

### Importación manual
**LinkBay → Importar**: recorra las categorías de eBay mediante el **desplegable**, marque los anuncios y pulse **«Importar selección»**.

### Pedidos de eBay
El módulo recrea sus pedidos de eBay en PrestaShop (cliente, dirección, productos), los marca como pagados y actualiza las existencias automáticamente.

### Panel
**LinkBay → Panel**: una lista de problemas a corregir, con **«Reparar automáticamente»** (p. ej. combinaciones obsoletas, fallos de importación, imágenes que faltan). Basta un clic.

---

## 7. Compatibilidad con sus otros módulos

- LinkBay gestiona **solo los productos asignados a eBay**. Nunca modifica los productos que gestiona en otro lugar.
- Nunca cambia los **ajustes fiscales globales** de la tienda.
- La tarjeta **«Compatibilidad y conflictos»** lista los módulos activos que también reaccionan a los cambios de producto.
- **IVA**: si un módulo de terceros gestiona el IVA, elija **«Sin regla de impuestos»** en LinkBay: ese módulo sigue funcionando, sin conflicto.

---

## 8. Solución de problemas

| Problema | Solución |
|---|---|
| «invalid_grant» al volver de eBay | La conexión ya se realizó (doble llamada del callback). Recargue el back office. |
| Anuncios no encontrados | Compruebe su **nombre de usuario de eBay** y los **marketplaces** seleccionados. |
| Precios sin cambios | Asegúrese de que una regla de precios coincide con el stock actual. |
| Conexión perdida | Pulse de nuevo **«Conectar con eBay»** en la configuración. |

---

## 9. Soporte

📧 **contact@beassistnow.com**: Beassisted está a su disposición para la configuración y cualquier duda.

---

*LinkBay · © Beassisted*

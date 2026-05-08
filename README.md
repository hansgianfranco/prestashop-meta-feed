# StockSync - Meta Catalog & Pixel Integration

**Autor:** Franco Caballero  
**Web:** [francocaballero.dev](https://francocaballero.dev)  
**GitHub:** [github.com/hansgianfranco](https://github.com/hansgianfranco)

---

## Descripción General
Este es un módulo nativo para PrestaShop (1.7 / 8.x) diseñado para sincronizar automáticamente tu catálogo de productos con Meta Commerce Manager (Facebook & Instagram Shop).

Cumple los requerimientos de un MVP funcional garantizando rendimiento, seguridad y consistencia en el seguimiento de eventos de eCommerce dinámico.

## Características
- **Feed XML Optimizado:** Generación on-the-fly sin consumo excesivo de memoria gracias al uso de `XMLWriter`. Evita bucles pesados.
- **Sincronización Real de Stock:** Mapeo automático de `in stock` y `out of stock` directo desde la base de datos de inventario.
- **URLs Amigables y Seguras:** Enlaces directos hacia los productos e imágenes utilizando conexiones HTTPS.
- **Protección por Token:** El feed XML solo puede ser accedido a través de una URL protegida con un token generado aleatoriamente.
- **Eventos de Meta Pixel (JS Hooks):** 
  - `PageView`
  - `ViewContent` (En página del producto)
  - `AddToCart` (Escucha de eventos AJAX nativos de PrestaShop 1.7+)
  - `Purchase` (En página de confirmación de pedido)
- **IDs Consistentes:** El atributo `content_ids` de los eventos del píxel coincide exactamente con el ID generado en el feed XML (`id_producto` o `id_producto-id_variante`) garantizando un 100% de coincidencia para Remarketing Dinámico.

## Requisitos
- PrestaShop 1.7.x o PrestaShop 8.x
- PHP 7.4 o superior
- URL Segura (HTTPS) habilitada en PrestaShop

## Instalación
1. Descarga el archivo `.zip` del módulo (`stocksync.zip`).
2. Entra a tu BackOffice de PrestaShop.
3. Ve a **Módulos > Gestor de Módulos > Subir un módulo**.
4. Sube el archivo `.zip` y espera a que se complete la instalación.
5. Haz clic en **Configurar**.

## Configuración
En el panel del módulo podrás encontrar las siguientes opciones:
- **Token de Seguridad:** Ya viene autogenerado, pero puedes cambiarlo.
- **Meta Pixel ID (Opcional):** Coloca el ID numérico de tu píxel para habilitar el seguimiento de los eventos dinámicos.
- **Incluir productos sin stock:** Puedes decidir si quieres mandar los productos agotados (Meta los marcará como "out of stock") o simplemente ignorarlos en el feed.

### Exportar a Meta Commerce Manager
1. Al configurar el módulo, verás una **URL de tu Feed**.
2. Copia ese enlace (ej. `https://dominio.com/module/stocksync/feed?token=abcdef123456`).
3. Ve a tu [Meta Commerce Manager](https://business.facebook.com/commerce_manager).
4. Ve a **Catálogo > Origen de Datos > Añadir nuevo origen**.
5. Selecciona "Data Feed" o "Feed Programado".
6. Pega la URL, establece la programación (ej. cada hora o diario) y completa la configuración.

## Pruebas y Validación
Para comprobar que los eventos del Píxel funcionan, instala la extensión de Chrome **Meta Pixel Helper**. Navega por tu tienda, mira un producto, agrégalo al carrito y finaliza una compra de prueba. Verás cómo los eventos se disparan de manera correcta y con el formato de IDs adecuado.

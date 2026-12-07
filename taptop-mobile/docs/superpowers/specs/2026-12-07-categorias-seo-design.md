# Categorías con SEO: URLs limpias, H1, guía y preguntas frecuentes

Fecha: 2026-12-07. Aprobado por Santi en el chat el mismo día.

## Por qué

La auditoría SEO del 2026-12-07 encontró que las 7 páginas de categoría son delgadas (84–134 palabras), con H1 de una palabra ("iPhone") y URL con parámetro (`/productos?categoria=iphone`). Son las páginas que deben posicionar las búsquedas generales de cada tipo de producto ("reloj apple watch", "celulares gama alta", "macbook precio colombia"), mientras que las búsquedas de un modelo concreto ya las cubren las fichas y /tips.

## Objetivos

- URLs limpias de primer nivel con 301 desde las viejas.
- H1 descriptivo con la keyword de la categoría.
- Guía de 150–250 palabras y 3–4 preguntas frecuentes por categoría, con schema FAQPage, escritas desde el reparto de keywords de abajo.
- Ajustar el título SEO donde el reparto lo pida.

## No objetivos

- No cambia el listado, las tarjetas ni los filtros (salvo sus enlaces).
- No se atacan búsquedas de un modelo concreto (son de la ficha o de /tips) ni "audífonos" genérico.
- No se escriben precios a mano.

## Anti-objetivos

- Que el texto empuje las tarjetas hacia abajo: la guía va DEBAJO de la cuadrícula.
- Que al filtrar sin recargar (site.js) quede la guía de otra categoría.
- Afirmaciones que dependan del stock (colores, capacidades, versión SIM) o datos no verificados.

## Approaches

1. **URLs de primer nivel `/iphone` + contenido en archivos PHP por categoría (elegido).** Reusa el motor de /tips (tokens en vivo, validación en selftest). URL corta con la keyword.
2. `/productos/iphone`: se cruza con `/productos/{slug}` de las fichas; descartado.
3. Mantener `?categoria=` y solo agregar texto: menos trabajo, pierde la URL limpia; Santi eligió la 1.

## Decisiones de Santi

- URLs: `/iphone`, `/samsung`, `/mac`, `/ipad`, `/apple-watch` (clave interna `relojes`), `/airpods`, `/accesorios`. `/productos?categoria=X` → 301 a la nueva; `?marca=` se conserva como parámetro (`/iphone?marca=apple` no aplica hoy, pero `/productos?marca=apple` sigue igual). Canonical sin `marca`.
- Reparto de keywords y H1 (tabla de abajo).
- Su OK basta para publicar; preview local antes del deploy.

| Clave | URL | H1 | Keywords (vol/mes, KD) | Preguntas |
|---|---|---|---|---|
| iphone | /iphone | iPhone en Colombia: precios y modelos | precio iphone 17 (2.900, 25), camara de iphone (2.900, 34), celulares apple | Cuánto vale un iPhone en Colombia; cuál tiene mejor cámara; eSIM o SIM física |
| samsung | /samsung | Celulares Samsung de gama alta: precios en Colombia | celulares gama alta (2.400, 25), celulares de gama alta (1.300, 23), precios de celulares samsung (1.000, 29), celulares samsung gama alta (880), marcas de celulares buenos (390, 21) | Cuál es el mejor Samsung de gama alta; plegable o barra |
| mac | /mac | MacBook y Mac mini: precios en Colombia | macbook precio (590, 32), macbook precio colombia (320, 31), macbook mini (260) | Qué MacBook comprar; Neo o Air |
| ipad | /ipad | iPad en Colombia: precios de iPad Pro, Air e iPad | apple ipad pro (320, 22); sin más datos en los CSV | Qué iPad comprar según el uso; Apple Pencil compatible |
| relojes | /apple-watch | Apple Watch en Colombia: precios del reloj de Apple | reloj apple watch (3.600, 32), reloj inteligente apple (1.000), reloj de iphone (720), apple watch precio colombia (480), apple watch ultra precio (480, 19), reloj iphone precio (320, 18) | Cuánto vale un Apple Watch; funciona con Android; GPS o celular |
| airpods | /airpods | AirPods originales: audífonos de iPhone con cancelación de ruido | audifonos de iphone (1.300, 34), audifonos cancelacion de ruido (880), audifonos tipo c (2.400, 24) | Cuáles AirPods comprar; funcionan con Android |
| accesorios | /accesorios | Accesorios para iPhone y iPad: cargadores y Apple Pencil | cargador apple (1.000, 24), cargador para iphone (720), accesorios para celulares (1.900, 27), accesorios celulares (880, 18) | Qué cargador necesita mi iPhone; qué Apple Pencil es compatible |

Título SEO: Apple Watch pasa a "Reloj Apple Watch: precio en Colombia"; los demás se revisan contra la tabla y solo cambian si la keyword principal no está.

## Reglas de contenido (las de /tips)

- Precios solo con tokens `{precio:slug}` (precio de contado). Specs con `{spec:slug:título}` o verificadas en apple.com/co o samsung.com/co, con la fuente en el comentario del archivo.
- Nada que dependa del stock. Agotados: "en nuestro catálogo", nunca "vendemos". Opciones de configurador: "Apple ofrece…".
- El cargador sin NFC es genérico, no de Apple. AirPods 5 no se venden.
- Español de Colombia, tuteo, sin relleno (humanizer).

## Lo que queda al constructor

Formato exacto del archivo de categoría, cómo se valida, el marcado de la sección y cómo site.js reemplaza la guía al filtrar.

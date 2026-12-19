<?php
/**
 * Detalle (6.2): solo especificaciones, sin texto comercial. Foto + selectores + dos precios +
 * "Comprar ahora", "Agregar al carrito" y "Confirmar disponibilidad" por WhatsApp, bloque de
 * confianza, slides y acordeón.
 * @var array $product vista de ProductPresenter::detail()
 * @var string $nav_category
 * @var ?array $guide texto propio y preguntas frecuentes (app/content/product-guides.php) o null
 * @var bool $changed viene de "Comprar ahora" con precio o disponibilidad distintos (?cambio=1)
 */
$uid = ui_id('pdp');
$current = $product['current'];
$business = (string) config('business_name');
$ctaTrack = $product['track'] + [
    'color' => $current['color'],
    'storage' => $current['storage'],
    'price_method' => 'efectivo',
    'price_shown' => $current['cash'],
];
?>
<div class="container">
  <nav class="breadcrumb" aria-label="Ruta de navegación">
    <ol>
      <li><a href="/productos">Productos</a></li>
      <li><a href="<?= e(category_url($nav_category)) ?>"><?= e(category_label($nav_category)) ?></a></li>
      <li aria-current="page"><?= e($product['name']) ?></li>
    </ol>
  </nav>

  <section class="pdp<?= $product['all_sold_out'] ? ' is-sold-out' : '' ?>" aria-labelledby="pdp-title" data-product-card>
    <div class="pdp__media<?= $product['gallery'] !== [] ? ' has-gallery' : '' ?>" data-gallery-wrap>
      <div class="pdp__plinth plinth" data-media>
        <?php partial('product-media', ['card' => $product, 'sizes' => '(max-width: 960px) 92vw, 640px', 'eager' => true]); ?>
      </div>
      <?php partial('gallery-thumbs', ['product' => $product]); ?>
    </div>

    <div class="pdp__info">
      <div class="pdp__head">
        <p class="pdp__brand"><?= e($product['brand_label']) ?></p>
        <h1 class="pdp__title" id="pdp-title"><?= e($product['name']) ?></h1>
        <?php if ($product['single_option'] !== null): ?>
        <p class="pdp__spec"><?= e($product['single_option']) ?></p>
        <?php endif; ?>
      </div>

      <?php partial('size-options', ['sizes' => $product['sizes'], 'uid' => $uid]); ?>
      <?php partial('config-options', ['card' => $product, 'uid' => $uid]); ?>
      <?php partial('color-swatches', ['card' => $product, 'uid' => $uid, 'size' => 'lg']); ?>
      <?php partial('price-block', ['card' => $product, 'size' => 'lg']); ?>

      <?php if (!empty($changed)): ?>
      <p class="cart__notice" role="status">El precio o la disponibilidad cambió: revisa antes de pagar.</p>
      <?php endif; ?>

      <div class="pdp__actions">
        <?php if (wompi() !== null): // Pago con Wompi al precio con tarjeta. Agotado: sin enlace y dice "No disponible". ?>
        <a class="btn btn--metal btn--block" <?= $current['buy'] !== null ? 'href="' . e($current['buy']) . '"' : 'role="link" aria-disabled="true"' ?> data-buy>
          <span data-buy-label><?= $current['buy'] !== null ? 'Comprar ahora' : 'No disponible' ?></span>
        </a>
        <?php endif; ?>
        <form method="post" action="<?= e(url('/carrito/agregar')) ?>" data-add-to-cart<?= $current['available'] ? '' : ' hidden' ?>>
          <input type="hidden" name="slug" value="<?= e($product['slug']) ?>">
          <input type="hidden" name="sku" value="<?= e((string) $current['sku']) ?>" data-add-sku>
          <input type="hidden" name="color" value="<?= e((string) $current['color']) ?>" data-add-color>
          <button class="btn <?= wompi() !== null ? 'btn--outline btn--lg' : 'btn--metal' ?> btn--block" type="submit"<?= track_attrs('add_to_cart', $ctaTrack) ?>><?= icon('cart', 'icon') ?><span>Agregar al carrito</span></button>
        </form>
        <?php // Apoyo al cliente: va al final y más discreto; comprar es la acción principal. ?>
        <a class="btn btn--wa-quiet btn--block" href="<?= e($current['wa']) ?>" target="_blank" rel="noopener noreferrer" data-cta<?= track_attrs('whatsapp_click', $ctaTrack) ?>>
          <?= icon('whatsapp', 'icon icon--wa') ?><span data-cta-label><?= e($current['cta']) ?></span>
        </a>
      </div>

      <ul class="trust" aria-label="Por qué comprar aquí">
<?php if ($product['brand_original']): ?>
        <li><?= icon('seal', 'icon') ?><span>Producto 100 % original.</span></li>
<?php endif; ?>
        <li><?= icon('shield', 'icon') ?><span><?= e(warranty_label(warranty_months_for($product['category']))) ?> de garantía directa con <?= e($business) ?>: si presenta un fallo, te lo cambiamos o te devolvemos tu dinero.</span></li>
        <li><?= icon('truck', 'icon') ?><span>Envío a toda Colombia en <?= e(delivery_label()) ?>, gratis desde <?= e(format_price((int) config('free_shipping_min'))) ?>.</span></li>
      </ul>
      <a class="text-link" href="/garantia">Garantía, cambios, reembolsos y envíos</a>
    </div>

    <script type="application/json" data-variants><?= json_for_script($product['client']) ?></script>
  </section>
</div>

<?php partial('description-slides', ['product' => $product]); ?>

<?php if (!empty($seo_intro)): ?>
<section class="container product-intro"><p><?= e($seo_intro) ?></p></section>
<?php endif; ?>

<section class="container section specs-section" aria-labelledby="specs-title">
  <div class="specs-section__head">
    <h2 class="section-title" id="specs-title">Características</h2>
    <p class="specs-section__lede">Toca cada característica para ver el detalle.</p>
  </div>
  <div class="specs-section__body">
    <?php partial('specs-accordion', ['specs' => $product['specs'], 'status' => $product['specs_status']]); ?>
  </div>
</section>

<?php if (!empty($guide)): ?>
<section class="container section product-guide" aria-label="Guía de compra">
  <?php partial('content-blocks', ['blocks' => $guide['blocks'], 'faq' => $guide['faq'], 'faq_id' => 'product-faq-title']); ?>
</section>
<?php endif; ?>

<?php if (!empty($tips)): ?>
<section class="container section tip-links" aria-labelledby="tip-links-title">
  <h2 class="section-title tip-links__title" id="tip-links-title">Tips relacionados</h2>
  <ul class="tip-list">
    <?php foreach ($tips as $tip): ?>
    <li><?php partial('tip-card', ['tip' => $tip, 'heading' => 'h3']); ?></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<span hidden data-track-onload<?= track_attrs('view_item', $product['track'] + [
    'color' => $current['color'],
    'storage' => $current['storage'],
    'price_shown' => $current['cash'],
]) ?>></span>

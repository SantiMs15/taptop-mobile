<?php
/**
 * Cuerpo de un artículo de /tips o de la guía de una categoría: bloques y preguntas frecuentes.
 * Los textos pasan por tip_inline(), que escapa y resuelve los tokens en vivo.
 * @var list<array> $blocks h2, p, ul, ol, dl; los 'products' (solo tips) ya traen tarjetas de ProductPresenter::card();
 *      'colores' trae el slug del producto y se pinta como galería con la foto de cada color (product_color_gallery)
 * @var list<array> $faq preguntas [['q' => …, 'a' => …], …]; vacía = sin sección
 * @var string $faq_id id del título de la sección de preguntas (único en la página)
 */
$faq = (array) ($faq ?? []);
$faq_id = (string) ($faq_id ?? 'faq-title');
?>
  <div class="tip__body">
    <?php foreach ($blocks as $block): ?>
      <?php $type = (string) array_key_first($block); $value = $block[$type]; ?>
      <?php if ($type === 'h2'): ?>
      <h2><?= tip_inline($value) ?></h2>
      <?php elseif ($type === 'p'): ?>
      <p><?= tip_inline($value) ?></p>
      <?php elseif ($type === 'ul' || $type === 'ol'): ?>
      <<?= $type ?>><?php foreach ($value as $item): ?><li><?= tip_inline($item) ?></li><?php endforeach; ?></<?= $type ?>>
      <?php elseif ($type === 'dl'): ?>
      <dl class="tip__data"><?php foreach ($value as $term => $detail): ?><dt><?= tip_inline((string) $term) ?></dt><dd><?= tip_inline($detail) ?></dd><?php endforeach; ?></dl>
      <?php elseif ($type === 'products'): ?>
      <div class="grid-cards tip__products">
        <?php foreach ($value as $card): ?>
          <?php partial('product-card', ['card' => $card]); ?>
        <?php endforeach; ?>
      </div>
      <?php elseif ($type === 'colores'): ?>
      <?php $galleryProduct = product_repository()->findBySlug((string) $value); $gallery = $galleryProduct !== null ? product_color_gallery($galleryProduct) : []; ?>
      <?php if ($gallery !== []): ?>
      <ul class="tip__colors">
        <?php foreach ($gallery as $item): ?>
        <li class="tip__color">
          <a class="tip__color-link" href="<?= e($item['href']) ?>">
            <span class="plinth tip__color-plinth"><img class="tip__color-img" src="<?= e($item['image']) ?>"<?= image_srcset_attrs($item['image'], '(max-width: 600px) 31vw, 120px') ?> width="1200" height="1500"
                 alt="<?= e($item['alt']) ?>" loading="lazy" decoding="async"></span>
            <span class="tip__color-name"><span class="tip__color-dot" style="--dot: <?= e($item['hex']) ?>" aria-hidden="true"></span><?= e($item['name']) ?></span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>

  <?php if ($faq !== []): ?>
  <section class="tip__faq" aria-labelledby="<?= e($faq_id) ?>">
    <h2 id="<?= e($faq_id) ?>">Preguntas frecuentes</h2>
    <?php foreach ($faq as $item): ?>
    <details class="tip__faq-item">
      <summary><?= tip_inline($item['q']) ?></summary>
      <p><?= tip_inline($item['a']) ?></p>
    </details>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

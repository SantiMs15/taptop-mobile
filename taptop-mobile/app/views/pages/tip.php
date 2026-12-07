<?php
/**
 * Artículo de /tips: bloques (h2, p, ul, ol, dl y tarjetas de producto), preguntas frecuentes y relacionados.
 * Los textos de bloques y preguntas pasan por tip_inline(), que escapa y resuelve los tokens en vivo.
 * @var array $tip artículo de tip_find()
 * @var list<array> $blocks bloques del artículo; los 'products' ya traen tarjetas de ProductPresenter::card()
 * @var list<array> $related artículos relacionados
 */
$faq = (array) ($tip['faq'] ?? []);
?>
<article class="container tip">
  <nav class="breadcrumb" aria-label="Ruta de navegación">
    <ol>
      <li><a href="/tips">Tips</a></li>
      <li aria-current="page"><?= e($tip['title']) ?></li>
    </ol>
  </nav>

  <header class="tip__head">
    <h1 class="page-title tip__title"><?= e($tip['title']) ?></h1>
    <p class="tip__meta">Actualizado el <time datetime="<?= e($tip['updated']) ?>"><?= e(format_date_es($tip['updated'])) ?></time></p>
  </header>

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
      <?php endif; ?>
    <?php endforeach; ?>
  </div>

  <?php if ($faq !== []): ?>
  <section class="tip__faq" aria-labelledby="tip-faq-title">
    <h2 id="tip-faq-title">Preguntas frecuentes</h2>
    <?php foreach ($faq as $item): ?>
    <details class="tip__faq-item">
      <summary><?= tip_inline($item['q']) ?></summary>
      <p><?= tip_inline($item['a']) ?></p>
    </details>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <?php if ($related !== []): ?>
  <section class="tip__related" aria-labelledby="tip-related-title">
    <h2 id="tip-related-title">Sigue leyendo</h2>
    <ul class="tip-list">
      <?php foreach ($related as $other): ?>
      <li><?php partial('tip-card', ['tip' => $other, 'heading' => 'h3']); ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</article>

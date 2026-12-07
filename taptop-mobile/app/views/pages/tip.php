<?php
/**
 * Artículo de /tips: bloques (h2, p, ul, ol, dl y tarjetas de producto), preguntas frecuentes y relacionados.
 * Bloques y preguntas: partials/content-blocks.php (tip_inline() escapa y resuelve los tokens en vivo).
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

  <?php partial('content-blocks', ['blocks' => $blocks, 'faq' => $faq, 'faq_id' => 'tip-faq-title']); ?>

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

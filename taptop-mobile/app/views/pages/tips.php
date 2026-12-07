<?php
/**
 * Tips: lista de artículos (el más recientemente actualizado primero). Sin artículos, un aviso corto.
 * @var list<array> $tips artículos de tip_all()
 */
?>
<section class="page-head container tips-page__head">
  <p class="tips__eyebrow">Tips</p>
  <h1 class="page-title">Guías antes de comprar</h1>
  <p class="page-lede">Precios, comparativas y cómo sacarle provecho a tu equipo Apple o Samsung.</p>
</section>

<section class="container tips-page" aria-label="Artículos">
  <?php if ($tips === []): ?>
  <p class="tips-page__empty">Pronto publicaremos guías para ayudarte a elegir tu próximo equipo.</p>
  <?php else: ?>
  <ul class="tip-list">
    <?php foreach ($tips as $tip): ?>
    <li><?php partial('tip-card', ['tip' => $tip, 'heading' => 'h2']); ?></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

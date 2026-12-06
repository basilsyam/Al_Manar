<?php if (!empty($landingUnavailable)): ?>
    <div class="empty" role="status">
        <h2>تعذّر تحديث قائمة المنح</h2>
        <p>حاول مرة ثانية بعد نصف دقيقة.</p>
        <a class="btn" href="<?= $escape(almanar_url('/scholarships')) ?>#scholarships">إعادة تحميل المنح</a>
    </div>
    <?php return; ?>
<?php endif; ?>
<div class="results-head">
    <h2><?= $filters || $search !== '' ? 'نتائج البحث' : 'أحدث المنح' ?></h2>
    <?php if ($filters || $search !== ''): ?>
        <a class="clear-link" href="<?= $escape(almanar_url('/scholarships')) ?>#scholarships">مسح البحث والفلاتر</a>
    <?php endif; ?>
</div>

<?php if (!$rows): ?>
    <div class="empty">
        <p><?= $filters || $search !== '' ? 'ما لقينا منح مطابقة' : 'لا توجد منح منشورة حاليًا.' ?></p>
        <?php if ($filters || $search !== ''): ?>
            <a class="btn btn-outline" href="<?= $escape(almanar_url('/scholarships')) ?>#scholarships">مسح البحث والفلاتر</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="cards">
        <?php foreach ($rows as $row): ?>
            <?php
            $id = (int) $row['id'];
            $cats = $cardCategories[$id] ?? [];
            $deadlineMeta = almanar_deadline_meta($row['deadline'], $today);
            almanar_render_scholarship_card([
                'title'            => $row['title'],
                'deadline'         => $row['deadline'],
                'categories'       => $cats,
                'specialties'      => $cats['specialty'] ?? [],
                'image_path'       => ($img = $validImagePath($row['image_path'] ?? null)) !== null ? almanar_asset($img) : null,
                'countries'        => $cats['country'] ?? [],
                'degrees'          => $cats['degree'] ?? [],
                'fundings'         => $cats['funding'] ?? [],
                'deadline_text'    => $deadlineMeta['text'],
                'deadline_expired' => $deadlineMeta['expired'],
                'url'              => almanar_url('/scholarship/' . $id, $returnQuery),
            ], $escape, false);
            ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($number > 1 || $hasNext): ?>
    <?php $query = array_diff_key($returnQuery, ['n' => true]); ?>
    <nav class="pagination" aria-label="صفحات النتائج">
        <?php if ($number > 1): ?>
            <a class="btn btn-outline" href="<?= $escape(almanar_url('/scholarships', $query + ($number - 1 > 1 ? ['n' => $number - 1] : []))) ?>#scholarships">
                السابق
            </a>
        <?php endif; ?>

        <span class="page-indicator">صفحة <?= (int) $number ?></span>

        <?php if ($hasNext): ?>
            <a class="btn btn-outline" href="<?= $escape(almanar_url('/scholarships', $query + ['n' => $number + 1])) ?>#scholarships">
                التالي
            </a>
        <?php endif; ?>
    </nav>
<?php endif; ?>

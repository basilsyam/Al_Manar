<section class="form-card" aria-labelledby="categories-heading">
    <h2 id="categories-heading">إضافة تصنيف</h2>

    <?php if ($categoryMessage !== ''): ?>
        <p class="admin-status" role="status">
            <?= htmlspecialchars($categoryMessage, ENT_QUOTES, 'UTF-8') ?>
        </p>
    <?php endif; ?>

    <!-- إضافة تصنيف -->
    <form method="post" action="<?= htmlspecialchars(almanar_admin_url('dashboard'), ENT_QUOTES, 'UTF-8') ?>" class="dash-filter">
        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
        <input type="hidden" name="action" value="create_category">

        <div class="field-group">
            <label for="category-type">نوع التصنيف</label>
            <select id="category-type" name="category_type" required>
                <?php foreach ($categoryTypes as $value => $label): ?>
                    <option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field-group">
            <label for="category-name">اسم التصنيف</label>
            <input
                type="text"
                id="category-name"
                name="name"
                maxlength="150"
                required
            >
        </div>

        <div>
            <button class="btn-primary" type="submit">إضافة التصنيف</button>
        </div>
    </form>

    <?php if ($categories): ?>
        <details class="cat-drawer">
            <summary>إدارة التصنيفات الموجودة (<?= count($categories) ?>)</summary>

            <ul class="cat-manage-grid">
                <?php foreach ($categories as $category): ?>
                    <?php $id = (int) $category['id']; ?>

                    <li>
                        <form method="post" action="<?= htmlspecialchars(almanar_admin_url('dashboard'), ENT_QUOTES, 'UTF-8') ?>" class="admin-inline-form">
                            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                            <input type="hidden" name="id" value="<?= $id ?>">

                            <label class="cat-type-tag" for="category-<?= $id ?>">
                                <?= htmlspecialchars($categoryTypes[$category['category_type']] ?? $category['category_type'], ENT_QUOTES, 'UTF-8') ?>
                            </label>

                            <input
                                type="text"
                                id="category-<?= $id ?>"
                                name="name"
                                value="<?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="150"
                                required
                            >

                            <button class="btn-secondary" type="submit" name="action" value="rename_category">
                                حفظ
                            </button>

                            <button
                                class="btn-danger"
                                type="submit"
                                name="action"
                                value="delete_category"
                                formnovalidate
                                data-confirm="هل تريد حذف هذا التصنيف؟"
                            >
                                حذف
                            </button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>
</section>

export const NO_SUBCATEGORY = '__none__';

export function sameId(a, b) {
    if (a === null || a === undefined || a === '' || b === null || b === undefined || b === '') return false;
    return String(a) === String(b);
}

export function buildCategoriesFromProducts(products = []) {
    const map = new Map();

    products.forEach((product) => {
        const nestedProduct = product?.product || {};
        const categoryId = product?.category_id ?? nestedProduct.category_id;
        if (categoryId === null || categoryId === undefined || categoryId === '') return;

        const categoryName = product?.category_name ?? product?.category?.name ?? nestedProduct.category?.name ?? 'Sin Categoría';
        const subcategoryId = product?.subcategory_id ?? nestedProduct.subcategory_id ?? null;
        const subcategoryName = product?.subcategory_name ?? product?.subcategory?.name ?? nestedProduct.subcategory?.name ?? null;

        const key = String(categoryId);
        if (!map.has(key)) {
            map.set(key, { id: categoryId, name: categoryName, subcategories: [] });
        }

        const category = map.get(key);
        const subKey = subcategoryId ?? NO_SUBCATEGORY;
        if (!category.subcategories.some((sub) => String(sub.id) === String(subKey))) {
            category.subcategories.push({
                id: subKey,
                name: subcategoryId ? (subcategoryName || 'Sin subcategoría') : 'Sin subcategoría',
            });
        }
    });

    return Array.from(map.values());
}

export function productMatchesTaxonomy(
    product,
    categoryId,
    subcategoryId,
    { categoryKey = 'category_id', subcategoryKey = 'subcategory_id' } = {}
) {
    if (categoryId === null || categoryId === undefined || categoryId === '') return true;
    if (!sameId(product?.[categoryKey], categoryId)) return false;
    if (subcategoryId === null || subcategoryId === undefined || subcategoryId === '') return true;
    if (subcategoryId === NO_SUBCATEGORY) return !product?.[subcategoryKey];
    return sameId(product?.[subcategoryKey], subcategoryId);
}

export function productMatchesFilters(product, { categoryIds = [], subcategoryIds = [], search = '' } = {}) {
    if (categoryIds?.length) {
        const categoryId = product?.category_id ?? product?.product?.category_id ?? null;
        if (!categoryIds.some((id) => sameId(categoryId, id))) return false;
    }

    if (subcategoryIds?.length) {
        const subcategoryId = product?.subcategory_id ?? product?.product?.subcategory_id ?? null;
        const matchesSubcategory = subcategoryIds.some((id) =>
            id === NO_SUBCATEGORY ? !subcategoryId : sameId(subcategoryId, id)
        );
        if (!matchesSubcategory) return false;
    }

    const term = `${search || ''}`.trim().toLowerCase();
    if (term) {
        const name = product?.name ?? product?.product_name ?? product?.product?.name ?? '';
        const sku = product?.sku ?? product?.product_sku ?? product?.product?.sku ?? '';
        if (!`${name} ${sku}`.toLowerCase().includes(term)) return false;
    }

    return true;
}

// The part after the dot comes from the page (layouts/base): the product on screens, the bar's own name on its documents.
export function setPageTitle(title) {
    document.title = `${title} · ${document.documentElement.dataset.titleSuffix || 'ServeGrid'}`;
}

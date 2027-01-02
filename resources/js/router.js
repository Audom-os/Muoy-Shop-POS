import { createRouter, createWebHistory, START_LOCATION } from 'vue-router';
import { whenSignedOut } from './api';
import { forgetAnswers } from './kept';
import { adminHome, auth, checkUser, mayOpen, shop } from './store';
import ShopLayout from './layouts/ShopLayout.vue';
import Home from './pages/shop/Home.vue';

const router = createRouter({
    history: createWebHistory(),
    scrollBehavior(to, from, saved) {
        if (saved) return saved;
        if (history.state?.sameItem) return undefined;
        if (to.hash) return { el: to.hash, behavior: 'smooth' };
        return to.path === from.path ? undefined : { top: 0 };
    },
    routes: [
        { path: '/admin/login', name: 'login', component: () => import('./pages/admin/Login.vue'), meta: { title: 'ចូលគណនី' } },
        { path: '/admin/pos', name: 'pos', component: () => import('./pages/admin/Pos.vue'), meta: { auth: true, title: 'POS' } },
        {
            path: '/admin',
            component: () => import('./layouts/AdminLayout.vue'),
            meta: { auth: true },
            children: [
                { path: '', name: 'dashboard', component: () => import('./pages/admin/Dashboard.vue'), meta: { needs: ['reports'], title: 'ផ្ទាំងគ្រប់គ្រង' } },
                { path: 'sales', name: 'sales', component: () => import('./pages/admin/Sales.vue'), meta: { title: 'ការលក់' } },
                { path: 'sales/:id(\\d+)', name: 'sale', component: () => import('./pages/admin/SaleShow.vue'), meta: { title: 'វិក្កយបត្រ' } },
                { path: 'orders', name: 'orders', component: () => import('./pages/admin/Orders.vue'), meta: { title: 'ការបញ្ជាទិញ' } },
                { path: 'orders/:id(ORD-\\d+|\\d+)', name: 'order', component: () => import('./pages/admin/OrderShow.vue'), meta: { title: 'ការបញ្ជាទិញ' } },
                { path: 'products', name: 'products', component: () => import('./pages/admin/Products.vue'), meta: { needs: ['products', 'stock'], title: 'ទំនិញ' } },
                { path: 'products/new', name: 'product-new', component: () => import('./pages/admin/ProductForm.vue'), meta: { needs: ['products'], title: 'បន្ថែមទំនិញ' } },
                { path: 'products/:id(\\d+)', name: 'product-edit', component: () => import('./pages/admin/ProductForm.vue'), meta: { needs: ['products'], title: 'កែទំនិញ' } },
                { path: 'labels', name: 'labels', component: () => import('./pages/admin/Labels.vue'), meta: { needs: ['products', 'stock'], title: 'បោះពុម្ពស្លាក' } },
                { path: 'categories', name: 'categories', component: () => import('./pages/admin/Categories.vue'), meta: { needs: ['products'], title: 'ប្រភេទទំនិញ' } },
                { path: 'promotions', name: 'promotions', component: () => import('./pages/admin/Promotions.vue'), meta: { needs: ['products'], title: 'Promotion' } },
                { path: 'stock', name: 'stock', component: () => import('./pages/admin/Stock.vue'), meta: { needs: ['stock'], title: 'ប្រវត្តិស្តុក' } },
                { path: 'customers', name: 'customers', component: () => import('./pages/admin/Customers.vue'), meta: { title: 'អតិថិជន' } },
                { path: 'expenses', name: 'expenses', component: () => import('./pages/admin/Expenses.vue'), meta: { needs: ['expenses'], title: 'ចំណាយ' } },
                { path: 'reports', name: 'reports', component: () => import('./pages/admin/Reports.vue'), meta: { needs: ['reports'], title: 'របាយការណ៍' } },
                { path: 'users', name: 'users', component: () => import('./pages/admin/Users.vue'), meta: { owner: true, title: 'អ្នកប្រើប្រាស់' } },
                { path: 'settings', name: 'settings', component: () => import('./pages/admin/Settings.vue'), meta: { title: 'ការកំណត់' } },
            ],
        },
        {
            path: '/',
            component: ShopLayout,
            children: [
                { path: '', name: 'home', component: Home },
                { path: 'products', name: 'shop', component: () => import('./pages/shop/Products.vue'), meta: { title: 'ទំនិញ' } },
                { path: 'product/:id(\\d+)', name: 'product', component: () => import('./pages/shop/Product.vue'), meta: { ownTitle: true } },
                { path: 'cart', name: 'cart', component: () => import('./pages/shop/Cart.vue'), meta: { title: 'កន្ត្រក' } },
                { path: 'cart/done', name: 'order-done', component: () => import('./pages/shop/OrderDone.vue'), meta: { title: 'បានបញ្ជាទិញ' } },
                { path: 'returns', name: 'returns', component: () => import('./pages/shop/Policy.vue'), meta: { title: 'គោលការណ៍ប្ដូរ សងប្រាក់ និងដឹកជញ្ជូន' } },
                { path: 'privacy', name: 'privacy', component: () => import('./pages/shop/Policy.vue'), meta: { title: 'គោលការណ៍ឯកជនភាព' } },
                { path: ':any(.*)*', name: 'missing', component: () => import('./pages/shop/NotFound.vue'), meta: { title: 'រកមិនឃើញ' } },
            ],
        },
    ],
});

const reloaded = performance.getEntriesByType('navigation')[0]?.type === 'reload';

router.beforeEach(async (to, from) => {
    if (!to.meta.auth && to.name !== 'login') return true;
    const user = await checkUser().catch(() => null);
    if (to.meta.auth && !user) return { name: 'login', query: { next: to.fullPath } };
    if (to.name === 'login' && user) return adminHome();
    if (!mayOpen(to.meta)) return adminHome();
    // The app and bookmarks open /admin. Staff who may see it still find it in the menu.
    if (to.name === 'dashboard' && from === START_LOCATION && !reloaded) {
        const home = adminHome();
        if (home.name !== to.name) return home;
    }
    return true;
});

export const setTitle = (title) => {
    const name = shop.settings.shop_name || 'Muoy Shop';
    document.title = title ? `${title} · ${name}` : name;
};

router.afterEach((to) => { if (!to.meta.ownTitle) setTitle(to.meta.title); });

whenSignedOut(() => {
    auth.user = null;
    forgetAnswers(); // not the sales that still have to be sent
    if (router.currentRoute.value.meta.auth) router.push({ name: 'login', query: { next: router.currentRoute.value.fullPath } });
});

export default router;

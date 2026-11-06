import { createApp } from 'vue';
import router from './admin/router';
import AdminApp from './admin/App.vue';
import '../css/app.css';
import '../css/admin.css';

createApp(AdminApp).use(router).mount('#admin-app');

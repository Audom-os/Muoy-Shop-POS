import '../css/app.css';
import { createApp } from 'vue';
import App from './App.vue';
import { startLive } from './live';
import router from './router';

startLive(router);
createApp(App).use(router).mount('#app');

import './bootstrap';
import { createApp } from 'vue';
import SignatureForm from './components/SignatureForm.vue';

const app = createApp(SignatureForm);
app.mount('#app');

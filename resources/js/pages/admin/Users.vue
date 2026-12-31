<script setup>
import { reactive, ref } from 'vue';
import api from '../../api';
import FormField from '../../components/FormField.vue';
import Icon from '../../components/Icon.vue';
import Modal from '../../components/Modal.vue';
import { PERMISSIONS, ROLES } from '../../format';
import { auth, toast, toastError } from '../../store';

const list = ref(null);
const failed = ref(false);
const form = reactive({ id: null, name: '', email: '', password: '', role: 'staff', permissions: [], is_active: true });
const sales = ref(0);
const dialog = ref(null); // 'edit' | 'delete'
const errors = ref({});
const busy = ref(false);

const load = () => api.get('admin/users').then((users) => { list.value = users; failed.value = false; }).catch((e) => { failed.value = true; toastError(e); });
load();

function edit(u) {
    Object.assign(form, { id: u?.id ?? null, name: u?.name ?? '', email: u?.email ?? '', password: '', role: u?.role ?? 'staff', permissions: [...(u?.permissions ?? ['customers_edit', 'payment_edit'])], is_active: u?.is_active ?? true });
    sales.value = u?.sales_count ?? 0;
    errors.value = {};
    dialog.value = 'edit';
}

async function run(action, message) {
    busy.value = true;
    try {
        await action();
        dialog.value = null;
        toast(message);
        load();
    } catch (e) {
        errors.value = e.errors ?? {};
        toastError(e);
    } finally {
        busy.value = false;
    }
}
const save = () => run(() => (form.id ? api.put(`admin/users/${form.id}`, form) : api.post('admin/users', form)), 'បានរក្សាទុកអ្នកប្រើប្រាស់');
const remove = () => run(() => api.delete(`admin/users/${form.id}`), 'បានលុបអ្នកប្រើប្រាស់');
const about = { owner: 'ប្រើបានទាំងអស់', staff: 'លក់តាម POS មើលការលក់ ទទួលប្រាក់ និងបន្ថែមអតិថិជន។ ធីកខាងក្រោម ដើម្បីឱ្យធ្វើបានច្រើនជាងនេះ។' };

const all = PERMISSIONS.flatMap(([, items]) => Object.keys(items));
const names = Object.assign({}, ...PERMISSIONS.map(([, items]) => items));
function tick(key, on) {
    const now = new Set(form.permissions);
    if (on) now.add(key); else now.delete(key);
    // The delete button is inside the edit window, so one does not work without the other.
    if (key === 'customers_delete' && on) now.add('customers_edit');
    if (key === 'customers_edit' && !on) now.delete('customers_delete');
    form.permissions = all.filter((k) => now.has(k));
}
</script>

<template>
    <div class="space-y-4">
        <div class="panel flex items-center justify-between gap-4 p-4">
            <p class="text-[15px] text-soft">អ្នកដែលអាចចូល Admin បាន</p>
            <button type="button" class="btn btn-line border-ink" @click="edit(null)"><Icon name="plus" />បន្ថែម</button>
        </div>
        <p v-if="!list" class="py-16 text-center text-soft">{{ failed ? 'មិនអាចផ្ទុកបានទេ' : 'កំពុងផ្ទុក…' }}</p>
        <div v-else class="card-grid">
            <article v-for="u in list" :key="u.id" class="card flex flex-col p-3 sm:p-4" :class="!u.is_active && 'bg-mist'">
                <div class="flex items-start justify-between gap-1">
                    <h2 class="min-w-0 pt-1.5 text-base wrap-break-word" :class="!u.is_active && 'text-soft'">{{ u.name }}</h2>
                    <RouterLink v-if="u.id === auth.user.id" :to="{ name: 'settings' }" class="icon-btn -mt-0.5 -mr-1.5" aria-label="កែគណនីរបស់ខ្ញុំ"><Icon name="edit" /></RouterLink>
                    <button v-else type="button" class="icon-btn -mt-0.5 -mr-1.5" :aria-label="`កែ ${u.name}`" @click="edit(u)"><Icon name="edit" /></button>
                </div>
                <p class="text-sm break-all text-soft">{{ u.email }}</p>
                <p class="num mt-1 text-[15px]"><span class="text-soft">លក់បាន</span> {{ u.sales_count }} វិក្កយបត្រ</p>
                <p v-if="u.role === 'staff'" class="mt-1 text-sm text-soft">{{ u.permissions?.length ? `លក់ + ${all.filter((k) => u.permissions.includes(k)).map((k) => names[k][0]).join(' · ')}` : 'លក់តែប៉ុណ្ណោះ' }}</p>
                <p class="mt-auto flex flex-wrap gap-1.5 pt-3 text-sm font-medium">
                    <span class="rounded px-2 py-0.5" :class="u.role === 'owner' ? 'bg-ink text-white' : 'border border-line bg-white'">{{ ROLES[u.role] }}</span>
                    <span v-if="u.id === auth.user.id" class="rounded bg-good-bg px-2 py-0.5 text-good">ខ្ញុំ</span>
                    <span v-if="!u.is_active" class="rounded bg-bad-bg px-2 py-0.5 text-bad">បានបិទ</span>
                </p>
            </article>
        </div>

        <Modal v-if="dialog === 'edit'" :title="form.id ? 'កែអ្នកប្រើប្រាស់' : 'បន្ថែមអ្នកប្រើប្រាស់'" @close="dialog = null">
            <form class="space-y-4" autocomplete="off" @submit.prevent="save">
                <FormField v-slot="{ id }" label="ឈ្មោះ" :error="errors.name"><input :id="id" v-model="form.name" class="field" maxlength="100" required autofocus></FormField>
                <FormField v-slot="{ id }" label="អ៊ីមែល" hint="ប្រើសម្រាប់ចូលគណនី។ ឧ. dara@muoyshop.com" :error="errors.email"><input :id="id" v-model="form.email" type="email" class="field" maxlength="255" autocomplete="off" required></FormField>
                <FormField v-slot="{ id }" :label="form.id ? 'ពាក្យសម្ងាត់ថ្មី' : 'ពាក្យសម្ងាត់'" :hint="form.id ? 'ទុកទទេ បើមិនប្ដូរ។ យ៉ាងតិច 8 តួ។' : 'យ៉ាងតិច 8 តួ។ សូមកត់ទុកប្រាប់អ្នកប្រើ។'" :error="errors.password"><input :id="id" v-model="form.password" type="text" minlength="8" class="field" autocomplete="off" spellcheck="false" autocapitalize="off" :required="!form.id"></FormField>
                <fieldset>
                    <legend class="label">សិទ្ធិ</legend>
                    <div class="space-y-2">
                        <label v-for="(text, key) in ROLES" :key="key" class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 has-focus-visible:outline-2" :class="form.role === key ? 'border-ink ring-1 ring-ink' : 'border-line'">
                            <input v-model="form.role" type="radio" :value="key" class="mt-1.5 size-4 accent-ink">
                            <span><b class="font-medium">{{ text }}</b><span class="block text-sm text-soft">{{ about[key] }}</span></span>
                        </label>
                    </div>
                </fieldset>
                <fieldset v-if="form.role === 'staff'" class="rounded-lg border border-line px-4 pb-3">
                    <legend class="-ml-1 px-1 text-sm font-medium">អ្នកលក់នេះធ្វើអ្វីបានទៀត</legend>
                    <div class="flex justify-end gap-4 text-sm"><button type="button" class="link" @click="form.permissions = [...all]">ធីកទាំងអស់</button><button type="button" class="link" @click="form.permissions = []">ដោះទាំងអស់</button></div>
                    <template v-for="[group, items] in PERMISSIONS" :key="group">
                        <p class="mt-2 text-sm text-soft">{{ group }}</p>
                        <label v-for="([text, more], key) in items" :key="key" class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg py-1">
                            <input type="checkbox" class="size-5 shrink-0 accent-ink" :checked="form.permissions.includes(key)" @change="tick(key, $event.target.checked)">
                            <span class="text-[15px] leading-snug">{{ text }}<span v-if="more" class="block text-sm text-soft">{{ more }}</span></span>
                        </label>
                    </template>
                </fieldset>
                <label v-if="form.id" class="flex items-center gap-2"><input v-model="form.is_active" type="checkbox" class="size-4 accent-ink">អនុញ្ញាតឱ្យចូលប្រើ</label>
                <div class="flex gap-2">
                    <button class="btn btn-dark flex-1" :disabled="busy">រក្សាទុក</button>
                    <button v-if="form.id && !sales" type="button" class="btn btn-bad" @click="dialog = 'delete'">លុប</button>
                </div>
            </form>
        </Modal>
        <Modal v-if="dialog === 'delete'" title="លុបអ្នកប្រើប្រាស់នេះ?" @close="dialog = null">
            <p>«{{ form.name }}» នឹងមិនអាចចូល Admin បានទៀតទេ។</p>
            <div class="mt-5 flex justify-end gap-2"><button type="button" class="btn btn-line" @click="dialog = null">មិនលុប</button><button type="button" class="btn btn-bad" :disabled="busy" @click="remove">លុបអ្នកប្រើប្រាស់</button></div>
        </Modal>
    </div>
</template>

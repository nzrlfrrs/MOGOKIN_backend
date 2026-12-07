<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import StatusPill from '../../../components/admin/StatusPill.vue';

const props = defineProps({
    release: { type: Object, required: true },
    lastUpdated: { type: Object, default: null },
});

const version = ref(String(props.release?.latest_version ?? '1.6.18'));
const buildNumber = ref(Number(props.release?.latest_build ?? 31));
const minSupportedBuild = ref(Number(props.release?.min_supported_build ?? 1));
const forceUpdate = ref(Boolean(props.release?.force_update ?? false));
const releaseNotes = ref(String(props.release?.release_notes ?? ''));
const apkFile = ref(null);
const fileInputRef = ref(null);
const formErrors = ref({});
const isSubmitting = ref(false);
const isClearing = ref(false);
const copiedSha = ref(false);

watch(
    () => props.release,
    (next) => {
        if (!next) return;
        version.value = String(next.latest_version ?? '1.6.18');
        buildNumber.value = Number(next.latest_build ?? 31);
        minSupportedBuild.value = Number(next.min_supported_build ?? 1);
        forceUpdate.value = Boolean(next.force_update ?? false);
        releaseNotes.value = String(next.release_notes ?? '');
        apkFile.value = null;
        if (fileInputRef.value) {
            fileInputRef.value.value = '';
        }
    },
    { deep: true }
);

const formattedSize = computed(() => {
    const bytes = Number(props.release?.file_size_bytes ?? 0);
    if (!bytes) return '0 MB';
    return (bytes / (1024 * 1024)).toFixed(2).replace('.', ',') + ' MB';
});

const selectedFileSummary = computed(() => {
    const file = apkFile.value;
    if (!file) return null;
    const mb = (file.size / (1024 * 1024)).toFixed(2).replace('.', ',');
    return `${file.name} (${mb} MB)`;
});

function onFileChange(event) {
    const files = event.target?.files;
    apkFile.value = files && files.length > 0 ? files[0] : null;
}

async function copySha256() {
    const sha = props.release?.sha256;
    if (!sha || typeof navigator === 'undefined' || !navigator.clipboard) return;
    try {
        await navigator.clipboard.writeText(sha);
        copiedSha.value = true;
        window.setTimeout(() => {
            copiedSha.value = false;
        }, 1800);
    } catch {
        // Clipboard tidak tersedia di konteks non-HTTPS lokal.
    }
}

function submitRelease() {
    isSubmitting.value = true;
    formErrors.value = {};

    const payload = {
        version: String(version.value || '').trim(),
        build_number: Math.max(1, Math.round(Number(buildNumber.value) || 1)),
        min_supported_build: Math.max(1, Math.round(Number(minSupportedBuild.value) || 1)),
        force_update: forceUpdate.value ? 1 : 0,
        release_notes: String(releaseNotes.value || '').trim(),
    };
    if (apkFile.value) {
        payload.apk_file = apkFile.value;
    }

    router.post('/admin/app-release', payload, {
        forceFormData: true,
        preserveScroll: true,
        onError: (errors) => {
            formErrors.value = errors || {};
        },
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
}

function clearApk() {
    if (!props.release?.apk_available || isClearing.value) return;
    if (typeof window !== 'undefined' && !window.confirm('Hapus berkas APK aktif dari server? Pembaruan otomatis mobile akan nonaktif sampai APK baru diunggah.')) {
        return;
    }

    isClearing.value = true;
    router.delete('/admin/app-release', {
        preserveScroll: true,
        onFinish: () => {
            isClearing.value = false;
        },
    });
}
</script>

<template>
    <AdminLayout title="Rilis Aplikasi Mobile" page-title="Distribusi & Pembaruan APK Mobile">
        <div style="display: flex; flex-direction: column; gap: 24px;">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
                <div class="admin-card" style="padding: 18px;">
                    <div style="font-size: 12px; color: var(--color-neutral-500); font-weight: 600;">Versi Rilis Aktif</div>
                    <div style="font-size: 24px; font-weight: 800; color: var(--color-navy); margin-top: 6px;">
                        v{{ release.latest_version }}
                    </div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 4px;">
                        Build #{{ release.latest_build }} (min. support Build #{{ release.min_supported_build }})
                    </div>
                </div>

                <div class="admin-card" style="padding: 18px;">
                    <div style="font-size: 12px; color: var(--color-neutral-500); font-weight: 600;">Status Berkas APK</div>
                    <div style="margin-top: 8px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <StatusPill
                            :label="release.apk_available ? 'Tersedia di Server' : 'Belum Ada APK'"
                            :variant="release.apk_available ? 'success' : 'warning'"
                        />
                        <span v-if="release.apk_available" style="font-size: 12px; font-weight: 700; color: var(--color-navy);">
                            {{ formattedSize }}
                        </span>
                    </div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 6px;">
                        <span v-if="release.sha256" class="font-mono">
                            SHA-256: {{ release.sha256.slice(0, 14) }}...
                        </span>
                        <span v-else>Unggah APK release agar update otomatis aktif</span>
                    </div>
                </div>

                <div class="admin-card" style="padding: 18px;">
                    <div style="font-size: 12px; color: var(--color-neutral-500); font-weight: 600;">Mode Pembaruan</div>
                    <div style="margin-top: 8px;">
                        <StatusPill
                            :label="release.force_update ? 'Wajib Update (Blocking)' : 'Opsional (Bisa Nanti)'"
                            :variant="release.force_update ? 'danger' : 'info'"
                        />
                    </div>
                    <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 6px;">
                        Dipublikasikan: {{ lastUpdated?.updated_at_wib || release.published_at_wib || 'Belum pernah' }}
                    </div>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; align-items: start;">
                <section class="admin-card" style="padding: 22px;">
                    <h3 class="section-title" style="margin: 0 0 6px;">Publikasikan Versi / APK Baru</h3>
                    <p style="margin: 0 0 18px; font-size: 13px; color: var(--color-neutral-500);">
                        Unggah APK release resmi Android (`arm64-v8a` / universal). Checksum SHA-256 dihitung otomatis oleh server saat disimpan.
                    </p>

                    <form style="display: flex; flex-direction: column; gap: 16px;" @submit.prevent="submitRelease">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px;">
                            <div>
                                <label for="release-version" class="form-label">Versi SemVer (X.Y.Z)</label>
                                <input
                                    id="release-version"
                                    v-model="version"
                                    type="text"
                                    placeholder="1.6.19"
                                    class="admin-input"
                                    style="box-sizing: border-box;"
                                    required
                                >
                                <div v-if="formErrors.version" style="color: var(--color-brand-red); font-size: 12px; margin-top: 4px;">
                                    {{ formErrors.version }}
                                </div>
                            </div>

                            <div>
                                <label for="release-build" class="form-label">Build Number Android</label>
                                <input
                                    id="release-build"
                                    v-model.number="buildNumber"
                                    type="number"
                                    min="1"
                                    max="999999"
                                    class="admin-input"
                                    style="box-sizing: border-box;"
                                    required
                                >
                                <div v-if="formErrors.build_number" style="color: var(--color-brand-red); font-size: 12px; margin-top: 4px;">
                                    {{ formErrors.build_number }}
                                </div>
                            </div>
                        </div>

                        <div>
                            <label for="release-min-build" class="form-label">Build Minimum yang Masih Diizinkan</label>
                            <input
                                id="release-min-build"
                                v-model.number="minSupportedBuild"
                                type="number"
                                min="1"
                                max="999999"
                                class="admin-input"
                                style="box-sizing: border-box;"
                            >
                            <div style="font-size: 12px; color: var(--color-neutral-500); margin-top: 4px;">
                                Aplikasi dengan build di bawah nilai ini akan diminta melakukan pembaruan wajib.
                            </div>
                            <div v-if="formErrors.min_supported_build" style="color: var(--color-brand-red); font-size: 12px; margin-top: 4px;">
                                {{ formErrors.min_supported_build }}
                            </div>
                        </div>

                        <div>
                            <label for="release-notes" class="form-label">Catatan Rilis (Ditampilkan ke Pengendara &amp; Mitra)</label>
                            <textarea
                                id="release-notes"
                                v-model="releaseNotes"
                                rows="4"
                                maxlength="2000"
                                class="admin-input"
                                style="box-sizing: border-box; resize: vertical;"
                                placeholder="Tuliskan ringkasan fitur baru atau perbaikan bug..."
                            />
                            <div v-if="formErrors.release_notes" style="color: var(--color-brand-red); font-size: 12px; margin-top: 4px;">
                                {{ formErrors.release_notes }}
                            </div>
                        </div>

                        <div>
                            <label for="release-apk-file" class="form-label">Berkas APK Android (.apk, maks. 100 MB)</label>
                            <input
                                id="release-apk-file"
                                ref="fileInputRef"
                                type="file"
                                accept=".apk,application/vnd.android.package-archive"
                                class="admin-input"
                                style="box-sizing: border-box; padding: 8px 12px;"
                                @change="onFileChange"
                            >
                            <div v-if="selectedFileSummary" style="font-size: 12px; color: var(--color-green); font-weight: 600; margin-top: 4px;">
                                Siap diunggah: {{ selectedFileSummary }}
                            </div>
                            <div v-else-if="release.apk_available" style="font-size: 12px; color: var(--color-neutral-500); margin-top: 4px;">
                                Biarkan kosong jika hanya mengubah catatan atau mode pembaruan untuk Build #{{ release.latest_build }}.
                            </div>
                            <div v-if="formErrors.apk_file" style="color: var(--color-brand-red); font-size: 12px; margin-top: 4px;">
                                {{ formErrors.apk_file }}
                            </div>
                        </div>

                        <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; font-size: 13px; color: var(--color-navy);">
                            <input
                                v-model="forceUpdate"
                                type="checkbox"
                                style="margin-top: 3px; width: 16px; height: 16px; accent-color: var(--color-brand-red);"
                            >
                            <span>
                                <strong>Wajibkan Pembaruan (Force Update)</strong><br>
                                <span style="font-size: 12px; color: var(--color-neutral-500);">
                                    Menyembunyikan tombol Nanti Saja pada perangkat dengan build lebih lama.
                                </span>
                            </span>
                        </label>

                        <div style="display: flex; justify-content: flex-end; gap: 10px; padding-top: 6px; flex-wrap: wrap;">
                            <button
                                v-if="release.apk_available"
                                type="button"
                                class="btn btn-danger"
                                :disabled="isClearing || isSubmitting"
                                @click="clearApk"
                            >
                                {{ isClearing ? 'Menghapus...' : 'Hapus APK Aktif' }}
                            </button>
                            <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
                                {{ isSubmitting ? 'Mengunggah & Menyimpan...' : 'Publikasikan Rilis' }}
                            </button>
                        </div>
                    </form>
                </section>

                <section class="admin-card" style="padding: 22px; display: flex; flex-direction: column; gap: 16px;">
                    <div>
                        <h3 class="section-title" style="margin: 0 0 6px;">Ringkasan Endpoint &amp; Verifikasi</h3>
                        <p style="margin: 0; font-size: 13px; color: var(--color-neutral-500);">
                            Aplikasi Android memeriksa endpoint berikut saat startup maupun lewat tombol Cek Pembaruan di tab Akun.
                        </p>
                    </div>

                    <div style="background: var(--color-neutral-50); border: 1px solid var(--color-neutral-200); border-radius: 12px; padding: 14px; display: flex; flex-direction: column; gap: 10px;">
                        <div>
                            <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase;">Endpoint Cek Versi</div>
                            <code style="font-size: 12px; color: var(--color-navy); word-break: break-all;">GET /api/app-version?current_build={{ buildNumber }}</code>
                        </div>
                        <div>
                            <div style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase;">Endpoint Unduh APK</div>
                            <code style="font-size: 12px; color: var(--color-navy); word-break: break-all;">GET /api/app-version/apk</code>
                        </div>
                        <div v-if="release.sha256">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                                <span style="font-size: 11px; font-weight: 700; color: var(--color-neutral-500); text-transform: uppercase;">SHA-256 Checksum</span>
                                <button type="button" class="btn btn-subtle btn-sm" @click="copySha256">
                                    {{ copiedSha ? 'Tersalin' : 'Salin' }}
                                </button>
                            </div>
                            <code style="display: block; margin-top: 4px; font-size: 11px; color: var(--color-navy); word-break: break-all;">{{ release.sha256 }}</code>
                        </div>
                    </div>

                    <div v-if="release.apk_available && release.download_url" style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <a
                            :href="release.download_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="btn btn-outline"
                        >
                            Uji Unduh APK Langsung
                        </a>
                    </div>

                    <div class="alert alert-warning">
                        <strong>Catatan Keamanan:</strong> Sistem hanya menerima berkas ZIP/APK yang memiliki
                        <code>AndroidManifest.xml</code>, menghitung SHA-256 secara otomatis di server, dan menyimpan maksimal 2 build terakhir pada volume persisten.
                    </div>
                </section>
            </div>
        </div>
    </AdminLayout>
</template>

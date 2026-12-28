import { renderAnnouncementCard } from '../../assets/js/components/ui.js';
import { apiRequest } from '../../assets/js/core/api.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { initExternalSubmitButtons, setFormLoading } from '../../assets/js/shared/dialogs.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';

function displayDate(value) {
  if (!value) return '';
  const parts = String(value).split('-');
  if (parts.length !== 3) return value;
  return `${parts[2]}/${parts[1]}/${parts[0]}`;
}

export async function renderAdminSettingsPage(panel) {
  await renderShell({ pageTitle: 'Pengaturan', activeNav: 'settings' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const frag = await renderTemplate('modules/admin-settings/page.html');
    panel.replaceChildren(frag);
    initExternalSubmitButtons(panel);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Pengaturan',
      'Kelola branding, hari libur, perilaku roster absensi, dan pengumuman PKL.'
    );

    const messageEl = panel.querySelector('[data-settings-message]');
    const brandingForm = panel.querySelector('[data-branding-form]');
    const brandingSubmit = panel.querySelector('[data-branding-submit]');
    const holidayForm = panel.querySelector('[data-holiday-form]');
    const holidaySubmit = panel.querySelector('[data-holiday-submit]');
    const holidayList = panel.querySelector('[data-holiday-list]');
    const skipToggle = panel.querySelector('[data-skip-off-days]');
    const announcementForm = panel.querySelector('[data-announcement-form]');
    const announcementList = panel.querySelector('[data-announcement-list]');
    const announcementCancel = panel.querySelector('[data-announcement-cancel]');
    const announcementSubmit = panel.querySelector('[data-announcement-submit]');

    let announcements = [];
    let busy = false;

    const setMessage = (text, variant = 'info') => {
      messageEl.textContent = text || '';
      messageEl.className = `alert-banner alert-banner--${variant}`;
      messageEl.hidden = !text;
    };

    const renderHolidays = (holidays) => {
      holidayList.replaceChildren();
      if (!holidays.length) {
        const empty = document.createElement('li');
        empty.className = 'field-hint';
        empty.textContent = 'Belum ada hari libur yang ditambahkan.';
        holidayList.appendChild(empty);
        return;
      }
      holidays.forEach((holiday) => {
        const item = document.createElement('li');
        item.className = 'holiday-item';
        const date = document.createElement('span');
        date.className = 'holiday-item__date';
        date.textContent = displayDate(holiday.holiday_date);
        const name = document.createElement('span');
        name.className = 'holiday-item__name';
        name.textContent = holiday.name;
        const removeBtn = document.createElement('m-icon-button');
        removeBtn.setAttribute('type', 'button');
        removeBtn.setAttribute('aria-label', `Hapus hari libur ${holiday.name}`);
        removeBtn.setAttribute('icon', '<span class="material-symbols-outlined" aria-hidden="true">delete</span>');
        removeBtn.addEventListener('click', async () => {
          if (busy) return;
          busy = true;
          try {
            const res = await apiRequest(`/api/admin/holidays/${holiday.id}/delete`, { method: 'POST' });
            setMessage(res.message || 'Hari libur dihapus.', 'success');
            await loadHolidays();
          } catch (error) {
            setMessage(error.message || 'Gagal menghapus hari libur.', 'error');
          } finally {
            busy = false;
          }
        });
        item.append(date, name, removeBtn);
        holidayList.appendChild(item);
      });
    };

    const renderAnnouncements = async () => {
      announcementList.replaceChildren();
      if (!announcements.length) {
        const empty = document.createElement('p');
        empty.className = 'field-hint';
        empty.textContent = 'Belum ada pengumuman.';
        announcementList.appendChild(empty);
        return;
      }
      const cards = await Promise.all(announcements.map((item) => renderAnnouncementCard(item, {
        admin: true,
        onEdit: (target) => startEdit(target),
        onDelete: (target) => removeAnnouncement(target),
      })));
      announcementList.replaceChildren(...cards);
      observeConnectedShapes(announcementList);
    };

    const startEdit = (item) => {
      announcementForm.elements.id.value = String(item.id);
      announcementForm.elements.title.value = item.title;
      announcementForm.elements.body.value = item.body;
      announcementForm.elements.is_active.checked = Boolean(item.is_active);
      announcementSubmit.textContent = 'Perbarui Pengumuman';
      announcementCancel.hidden = false;
      announcementForm.scrollIntoView({ block: 'start', behavior: 'smooth' });
    };

    const resetAnnouncementForm = () => {
      announcementForm.reset();
      announcementForm.elements.id.value = '';
      announcementForm.elements.is_active.checked = true;
      announcementSubmit.textContent = 'Simpan Pengumuman';
      announcementCancel.hidden = true;
    };

    const removeAnnouncement = async (item) => {
      if (busy) return;
      busy = true;
      try {
        const res = await apiRequest(`/api/admin/announcements/${item.id}/delete`, { method: 'POST' });
        setMessage(res.message || 'Pengumuman dihapus.', 'success');
        await loadAnnouncements();
        if (announcementForm.elements.id.value === String(item.id)) resetAnnouncementForm();
      } catch (error) {
        setMessage(error.message || 'Gagal menghapus pengumuman.', 'error');
      } finally {
        busy = false;
      }
    };

    const loadHolidays = async () => {
      try {
        const data = await apiRequest('/api/admin/holidays', { noCache: true, skipDedup: true });
        renderHolidays(data.holidays || []);
        skipToggle.checked = Boolean(data.skip_off_days);
      } catch (error) {
        setMessage(error.message || 'Gagal memuat hari libur.', 'error');
      }
    };

    const loadAnnouncements = async () => {
      try {
        const data = await apiRequest('/api/announcements', { noCache: true, skipDedup: true });
        announcements = data.announcements || [];
        renderAnnouncements();
      } catch (error) {
        setMessage(error.message || 'Gagal memuat pengumuman.', 'error');
      }
    };

    holidayForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (busy) return;
      busy = true;
      if (holidaySubmit) holidaySubmit.disabled = true;
      setFormLoading(holidayForm, true);
      try {
        const res = await apiRequest('/api/admin/holidays', {
          method: 'POST',
          body: {
            holiday_date: holidayForm.elements.holiday_date.value,
            name: holidayForm.elements.name.value,
          },
        });
        holidayForm.reset();
        setMessage(res.message || 'Hari libur ditambahkan.', 'success');
        await loadHolidays();
      } catch (error) {
        setMessage(error.message || 'Gagal menambahkan hari libur.', 'error');
      } finally {
        busy = false;
        if (holidaySubmit) holidaySubmit.disabled = false;
        setFormLoading(holidayForm, false);
      }
    });

    skipToggle.addEventListener('change', async () => {
      if (busy) return;
      busy = true;
      try {
        const res = await apiRequest('/api/admin/settings/skip-off-days', {
          method: 'POST',
          body: { skip_off_days: skipToggle.checked ? '1' : '0' },
        });
        setMessage(res.message || 'Pengaturan disimpan.', 'success');
      } catch (error) {
        skipToggle.checked = !skipToggle.checked;
        setMessage(error.message || 'Gagal menyimpan pengaturan.', 'error');
      } finally {
        busy = false;
      }
    });

    announcementForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (busy) return;
      const id = announcementForm.elements.id.value;
      const body = {
        title: announcementForm.elements.title.value.trim(),
        body: announcementForm.elements.body.value.trim(),
        is_active: announcementForm.elements.is_active.checked ? '1' : '0',
      };
      if (!body.title || !body.body) {
        setMessage('Judul dan isi pengumuman wajib diisi.', 'error');
        return;
      }
      busy = true;
      announcementSubmit.disabled = true;
      setFormLoading(announcementForm, true);
      try {
        const endpoint = id ? `/api/admin/announcements/${id}` : '/api/admin/announcements';
        const res = await apiRequest(endpoint, { method: 'POST', body });
        setMessage(res.message || 'Pengumuman disimpan.', 'success');
        resetAnnouncementForm();
        await loadAnnouncements();
      } catch (error) {
        setMessage(error.message || 'Gagal menyimpan pengumuman.', 'error');
      } finally {
        busy = false;
        announcementSubmit.disabled = false;
        setFormLoading(announcementForm, false);
      }
    });

    announcementCancel.addEventListener('click', resetAnnouncementForm);

    const loadBranding = async () => {
      try {
        const data = await apiRequest('/api/branding', { noCache: true, skipDedup: true });
        brandingForm.elements.name.value = data.name === 'TugasMOT' ? '' : (data.name || '');
        brandingForm.elements.institution.value = data.institution || '';
        brandingForm.elements.tagline.value = data.tagline === 'Catatan harian PKL untuk siswa, guru pembimbing, dan pembimbing PKL.' ? '' : (data.tagline || '');
      } catch {
        // Branding form keeps defaults when unavailable.
      }
    };

    brandingForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (busy) return;
      busy = true;
      if (brandingSubmit) brandingSubmit.disabled = true;
      setFormLoading(brandingForm, true);
      try {
        const res = await apiRequest('/api/admin/settings/branding', {
          method: 'POST',
          body: {
            name: brandingForm.elements.name.value.trim(),
            institution: brandingForm.elements.institution.value.trim(),
            tagline: brandingForm.elements.tagline.value.trim(),
          },
        });
        setMessage(res.message || 'Branding disimpan.', 'success');
        await loadBranding();
      } catch (error) {
        setMessage(error.message || 'Gagal menyimpan branding.', 'error');
      } finally {
        busy = false;
        if (brandingSubmit) brandingSubmit.disabled = false;
        setFormLoading(brandingForm, false);
      }
    });

    panel._loadSettings = async () => {
      await Promise.all([loadBranding(), loadHolidays(), loadAnnouncements()]);
    };
  }

  await panel._loadSettings();
}

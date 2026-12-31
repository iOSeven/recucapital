import 'bootstrap';
import 'datatables.net-bs5';
import 'datatables.net-buttons-bs5';

import './sidebar';
import $ from 'jquery';

window.$ = window.jQuery = $;

$(document).ready(function () {

    $('#peopleTable').DataTable({

        pageLength: 10,

        responsive: true,

        ordering: true,

        searching: true,

        lengthChange: true,

        language: {
            url: "/vendor/datatables/es-MX.json"
        }

    });

    const crmTableLanguage = {
        processing: 'Cargando...',
        search: 'Buscar:',
        lengthMenu: 'Mostrar _MENU_ registros',
        info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
        infoEmpty: 'No hay registros',
        infoFiltered: '(filtrado de _MAX_ registros)',
        zeroRecords: 'No se encontraron resultados',
        emptyTable: 'No hay registros disponibles',
        paginate: { first: 'Primero', previous: 'Anterior', next: 'Siguiente', last: 'Último' },
    };

    $('table[data-crm-table]').each(function () {
        if ($.fn.dataTable.isDataTable(this)) return;

        const tableElement = this;
        const serverSide = this.dataset.serverSide === 'true';
        const extraFilters = JSON.parse(this.dataset.extraFilters || '[]');
        const options = {
            processing: serverSide,
            serverSide,
            pageLength: 10,
            lengthMenu: [[10, 25, 50], [10, 25, 50]],
            ordering: true,
            searching: true,
            autoWidth: false,
            order: [],
            language: crmTableLanguage,
        };

        if (serverSide) {
            const safeText = $.fn.dataTable.render.text();
            options.ajax = {
                url: this.dataset.source,
                data: (data) => {
                    const filter = document.querySelector(this.dataset.filter);
                    if (filter) data.company_id = filter.value;
                    extraFilters.forEach(({ selector, name }) => {
                        const extraFilter = document.querySelector(selector);
                        if (extraFilter) data[name] = extraFilter.value;
                    });
                },
            };
            options.columns = JSON.parse(this.dataset.columns).map((column) => {
                if (column.type === 'action') {
                    return {
                        data: column.data,
                        orderable: false,
                        searchable: false,
                        render: (value, type) => type === 'display'
                            ? '<button class="lb-btn lb-btn-outline" type="button" data-crm-select><i class="bi bi-pencil-square"></i> Editar</button><button class="lb-btn lb-btn-danger" type="button" data-crm-no-select data-delete-contact><i class="bi bi-trash"></i></button>'
                            : value,
                    };
                }
                if (column.type === 'select') {
                    return {
                        data: column.data,
                        orderable: false,
                        searchable: false,
                        render: (value, type) => type === 'display'
                            ? `<input type="checkbox" class="crm-row-checkbox" data-crm-row-select data-crm-no-select value="${safeText.display(value ?? '', type)}" aria-label="Seleccionar registro">`
                            : value,
                    };
                }

                return {
                    ...column,
                    render: (value, type) => safeText.display(value ?? '—', type),
                };
            });
            options.createdRow = (row, data) => {
                if (data.crm_record) row.dataset.crmRecord = JSON.stringify(data.crm_record);
            };
        }

        $(this).DataTable(options);
        extraFilters.forEach(({ selector }) => {
            document.querySelector(selector)?.addEventListener('change', () => {
                $(tableElement).DataTable().ajax.reload();
            });
        });
    });

});

document.addEventListener('DOMContentLoaded', () => {
    const setValue = (form, name, value) => {
        const controls = Array.from(form.elements).filter((control) =>
            control.name === name || control.name === `${name}[]`
        );
        const checkboxes = controls.filter((control) => control.type === 'checkbox');

        if (checkboxes.length > 0) {
            if (Array.isArray(value)) {
                const selected = new Set(value.map(String));
                checkboxes.forEach((checkbox) => {
                    checkbox.checked = selected.has(checkbox.value);
                });
            } else {
                checkboxes.forEach((checkbox) => {
                    checkbox.checked = Boolean(value);
                });
            }

            return;
        }

        const control = controls.find((field) => field.type !== 'hidden') ?? controls[0];
        if (!control) return;

        if (control instanceof HTMLSelectElement && control.multiple && Array.isArray(value)) {
            const selected = new Set(value.map(String));
            Array.from(control.options).forEach((option) => {
                option.selected = selected.has(option.value);
            });
        } else {
            control.value = value ?? '';
        }
    };

    const resetForm = (form) => {
        form.reset();
        form.action = form.dataset.createAction;
        form.dataset.recordId = '';

        const recordId = form.elements.namedItem('record_id');
        if (recordId) recordId.value = '';

        const method = form.querySelector('[data-crm-method]');
        if (method) method.disabled = true;

        const title = form.closest('.crm-editor-card')?.querySelector('[data-crm-form-title]')
            ?? form.querySelector('[data-crm-form-title]');
        if (title) title.textContent = form.dataset.createTitle;

        const submit = form.querySelector('[data-crm-submit]');
        if (submit) submit.textContent = form.dataset.createLabel;

        form.querySelectorAll('[data-crm-required-on-create]').forEach((field) => {
            field.required = true;
        });

        document.querySelectorAll('[data-crm-record].is-selected').forEach((row) => {
            row.classList.remove('is-selected');
        });
        form.dispatchEvent(new CustomEvent('crm:reset'));
    };

    document.querySelectorAll('[data-crm-form]').forEach((form) => {
        form.querySelectorAll('[data-crm-reset]').forEach((button) => {
            button.addEventListener('click', () => resetForm(form));
        });
    });

    document.querySelectorAll('[data-crm-reset-target]').forEach((button) => {
        button.addEventListener('click', () => {
            const form = document.querySelector(button.dataset.crmResetTarget);
            if (form) resetForm(form);
        });
    });

    document.addEventListener('click', (event) => {
        const row = event.target.closest('[data-crm-record]');
        if (!row || event.target.closest('[data-crm-no-select]')) return;

        const form = document.querySelector(row.dataset.crmForm || 'form[data-crm-form]');
        if (!form) return;

        let record;
        try {
            record = JSON.parse(row.dataset.crmRecord);
        } catch (error) {
            console.error('No se pudo leer el registro seleccionado.', error);
            return;
        }

        if (!record?.values || !record?.updateUrl) return;

        Object.entries(record.values).forEach(([name, value]) => {
            setValue(form, name, value);
        });

        form.querySelectorAll('input[type="password"]').forEach((field) => {
            field.value = '';
        });

        form.action = record.updateUrl;
        form.dataset.recordId = String(record.values.id ?? '');
        const recordId = form.elements.namedItem('record_id');
        if (recordId) recordId.value = String(record.values.record_id ?? record.values.id ?? '');

        const method = form.querySelector('[data-crm-method]');
        if (method) method.disabled = false;

        form.querySelectorAll('[data-crm-required-on-create]').forEach((field) => {
            field.required = false;
        });

        const title = form.closest('.crm-editor-card')?.querySelector('[data-crm-form-title]')
            ?? form.querySelector('[data-crm-form-title]');
        if (title) title.textContent = form.dataset.updateTitle;

        const submit = form.querySelector('[data-crm-submit]');
        if (submit) submit.textContent = form.dataset.updateLabel;

        document.querySelectorAll('[data-crm-record].is-selected').forEach((selectedRow) => {
            selectedRow.classList.remove('is-selected');
        });
        row.classList.add('is-selected');
        form.dispatchEvent(new CustomEvent('crm:record-selected', { detail: record }));
        form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
});


document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('.sync-form');

    if (!form) return;

    form.addEventListener('submit', () => {
        const button = form.querySelector('.sync-button');

        if (!button) return;

        button.disabled = true;
        button.innerHTML = `
            <i class="bi bi-arrow-repeat"></i>
            Sincronizando...
        `;
    });
});

import { Controller } from '@hotwired/stimulus';

const UNUSUAL_WEIGHT_LIMIT = 300;
const UNUSUAL_REPS_LIMIT = 50;

// Kontroler Stimulus zarządzający ćwiczeniami, seriami, autouzupełnianiem i ostrzeżeniami (WBS 4.2.3 i 4.2.4).
export default class extends Controller {
    static targets = [
        'nameInput',
        'dateInput',
        'confirmUnusualInput',
        'list',
        'emptyState',
        'errorSummary',
        'errorSummaryTitle',
        'errorSummaryList',
        'statusArea',
        'pickerOverlay',
        'pickerModal',
        'pickerSearch',
        'pickerList',
        'pickerEmpty',
        'groupChip',
        'quickName',
        'quickGroup',
        'quickCreateError',
        'deleteOverlay',
        'deleteModal',
        'deleteDescription',
    ];

    static values = {
        unitReps: String,
        unitWeight: String,
        columnSet: String,
        columnReps: String,
        columnWeight: String,
        addSet: String,
        autofillHint: String,
        autofilledNotice: String,
        warningTitle: String,
        warningWeight: String,
        warningReps: String,
        warningConfirm: String,
        warningFix: String,
        warningConfirmedState: String,
        removeExerciseAria: String,
        removeSetAria: String,
        repsLabel: String,
        weightLabel: String,
        deleteDescription: String,
        setsOne: String,
        setsFew: String,
        setsMany: String,
        errorNameRequired: String,
        errorDateRequired: String,
        errorRepsRequired: String,
        errorRepsInvalid: String,
        errorRepsNegative: String,
        errorWeightRequired: String,
        errorWeightInvalid: String,
        errorWeightNegative: String,
        fieldNameLabel: String,
        fieldDateLabel: String,
        summaryFieldRequired: String,
        summaryHeadingOne: String,
        summaryHeadingFew: String,
        summaryHeadingMany: String,
        summaryBadgeOne: String,
        summaryBadgeFew: String,
        summaryBadgeMany: String,
        summaryRepsMissing: String,
        summaryRepsNegative: String,
        summaryWeightMissing: String,
        summaryWeightNegative: String,
        summaryExerciseSet: String,
    };

    connect() {
        this.selectedGroup = '';
        this.pendingDeleteCard = null;
        this.lastFocus = null;
        this.confirmedWarnings = new Map();
        this.reindexAll();
    }

    openPicker(event) {
        this.lastFocus = event.currentTarget;
        this.pickerOverlayTarget.hidden = false;
        this.pickerModalTarget.setAttribute('open', '');
        this.quickCreateErrorTarget.hidden = true;
        this.quickCreateErrorTarget.textContent = '';
        this.pickerSearchTarget.focus();
    }

    closePicker() {
        this.pickerOverlayTarget.hidden = true;
        this.pickerModalTarget.removeAttribute('open');
        this.restoreFocus();
    }

    selectGroup(event) {
        const button = event.currentTarget;
        this.selectedGroup = button.dataset.group || '';

        for (const chip of this.groupChipTargets) {
            chip.setAttribute('aria-pressed', String(chip === button));
        }

        this.filterCatalog();
    }

    filterCatalog() {
        const query = this.pickerSearchTarget.value.trim().toLowerCase();
        let visibleCount = 0;

        for (const item of this.pickerListTarget.querySelectorAll('[data-catalog-item]')) {
            const matchesQuery = query === '' || (item.dataset.name || '').includes(query);
            const matchesGroup = this.selectedGroup === '' || (item.dataset.group || '') === this.selectedGroup;
            const visible = matchesQuery && matchesGroup;
            item.hidden = !visible;
            if (visible) {
                visibleCount += 1;
            }
        }

        this.pickerEmptyTarget.hidden = visibleCount > 0;
    }

    pickExercise(event) {
        const button = event.currentTarget;
        this.appendExerciseCard(
            button.dataset.exerciseId,
            button.dataset.exerciseName,
            button.dataset.exerciseGroup || ''
        );
        this.closePicker();
    }

    async createCustomExercise() {
        const container = this.quickNameTarget.closest('[data-quick-create-url]');
        const name = this.quickNameTarget.value.trim();
        const muscleGroup = this.quickGroupTarget.value.trim();

        this.quickCreateErrorTarget.hidden = true;
        this.quickCreateErrorTarget.textContent = '';

        const formData = new FormData();
        formData.set('_csrf_token', container.dataset.quickCreateCsrf);
        formData.set('name', name);
        formData.set('muscle_group', muscleGroup);

        try {
            const response = await fetch(container.dataset.quickCreateUrl, {
                method: 'POST',
                body: formData,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });

            const payload = await response.json();
            if (!response.ok) {
                const firstError = payload.error || Object.values(payload.errors || {})[0] || '';
                this.quickCreateErrorTarget.textContent = firstError;
                this.quickCreateErrorTarget.hidden = false;
                return;
            }

            this.appendExerciseCard(String(payload.id), payload.name, payload.muscle_group || '');
            this.quickNameTarget.value = '';
            this.quickGroupTarget.value = '';
            this.closePicker();
        } catch {
            this.quickCreateErrorTarget.hidden = false;
        }
    }

    appendExerciseCard(exerciseId, exerciseName, muscleGroup) {
        const card = document.createElement('article');
        card.className = 'workout-exercise-card';
        card.dataset.exerciseCard = '';
        card.dataset.exerciseId = exerciseId;
        card.dataset.exerciseName = exerciseName;

        const hiddenId = document.createElement('input');
        hiddenId.type = 'hidden';
        hiddenId.value = exerciseId;
        hiddenId.dataset.fieldName = 'exercise_id';
        card.appendChild(hiddenId);

        const header = document.createElement('header');
        header.className = 'workout-exercise-card-header';

        const identity = document.createElement('div');
        identity.className = 'workout-exercise-identity';
        identity.innerHTML = `<span class="workout-exercise-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M2 12h2m4 0h8m4 0h2"/><rect x="4" y="6" width="4" height="12" rx="1"/><rect x="16" y="6" width="4" height="12" rx="1"/>
            </svg></span>`;

        const titleWrap = document.createElement('div');
        const heading = document.createElement('h3');
        heading.className = 'workout-exercise-name';
        heading.textContent = exerciseName;
        titleWrap.appendChild(heading);

        if (muscleGroup) {
            const groupEl = document.createElement('p');
            groupEl.className = 'workout-exercise-group';
            groupEl.textContent = muscleGroup;
            titleWrap.appendChild(groupEl);
        }

        identity.appendChild(titleWrap);
        header.appendChild(identity);

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'workout-icon-btn workout-icon-btn--danger';
        removeBtn.dataset.action = 'workout-exercises#requestRemoveExercise';
        removeBtn.setAttribute('aria-label', `${this.removeExerciseAriaValue}: ${exerciseName}`);
        removeBtn.innerHTML = `<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 6h18M9 6V3h6v3m4 0-1 15H6L5 6m5 4v7m4-7v7"/></svg>`;
        header.appendChild(removeBtn);
        card.appendChild(header);

        const setsHeader = document.createElement('div');
        setsHeader.className = 'workout-sets-header';
        setsHeader.setAttribute('aria-hidden', 'true');
        for (const label of [this.columnSetValue, this.columnRepsValue, this.columnWeightValue, '']) {
            const span = document.createElement('span');
            span.textContent = label;
            setsHeader.appendChild(span);
        }
        card.appendChild(setsHeader);

        const setsList = document.createElement('div');
        setsList.className = 'workout-sets-list';
        setsList.dataset.setsList = '';
        setsList.appendChild(this.createSetRowElement('', '', false));
        card.appendChild(setsList);

        const footer = document.createElement('div');
        footer.className = 'workout-exercise-footer';
        const addSetBtn = document.createElement('button');
        addSetBtn.type = 'button';
        addSetBtn.className = 'workout-btn workout-btn--sm';
        addSetBtn.dataset.action = 'workout-exercises#addSet';
        addSetBtn.innerHTML = `<span aria-hidden="true">+</span> ${this.escapeHtml(this.addSetValue)}`;
        footer.appendChild(addSetBtn);

        const hint = document.createElement('span');
        hint.className = 'workout-autofill-hint';
        hint.textContent = this.autofillHintValue;
        footer.appendChild(hint);

        card.appendChild(footer);

        this.listTarget.appendChild(card);
        this.reindexAll();
        this.dispatchChanged();

        const firstInput = card.querySelector('input[data-set-field="repetitions"]');
        if (firstInput) {
            firstInput.focus();
        }
    }

    addSet(event) {
        const card = event.currentTarget.closest('[data-exercise-card]');
        const setsList = card.querySelector('[data-sets-list]');
        const rows = setsList.querySelectorAll('[data-set-row]');
        const lastRow = rows.length > 0 ? rows[rows.length - 1] : null;

        // Autouzupełnianie kolejnej serii wartościami z poprzedniej serii (ĆW-9, UŻY-4).
        const prevReps = lastRow
            ? lastRow.querySelector('input[data-set-field="repetitions"]').value.trim()
            : '';
        const prevWeight = lastRow
            ? lastRow.querySelector('input[data-set-field="weight"]').value.trim()
            : '';
        const wasAutofilled = prevReps !== '' || prevWeight !== '';

        // Wyczyść wcześniejsze powiadomienia o autouzupełnieniu w tym ćwiczeniu.
        for (const oldNote of card.querySelectorAll('[data-autofill-note]')) {
            oldNote.remove();
        }

        const newRow = this.createSetRowElement(prevReps, prevWeight, wasAutofilled);
        setsList.appendChild(newRow);
        this.reindexAll();

        // Sprawdź ewentualne ostrzeżenia o nietypowych wartościach dla skopiowanych danych.
        for (const input of newRow.querySelectorAll('input[data-set-field]')) {
            if (input.value.trim() !== '') {
                this.evaluateUnusualWarning(input);
            }
        }

        this.dispatchChanged();

        const repsInput = newRow.querySelector('input[data-set-field="repetitions"]');
        if (repsInput) {
            repsInput.focus();
            repsInput.select();
        }
    }

    removeSet(event) {
        const row = event.currentTarget.closest('[data-set-row]');
        const setsList = row.closest('[data-sets-list]');
        if (setsList.querySelectorAll('[data-set-row]').length <= 1) {
            const card = row.closest('[data-exercise-card]');
            this.openDeleteExerciseModal(card, event.currentTarget);
            return;
        }

        row.remove();
        this.reindexAll();
        this.dispatchChanged();
    }

    requestRemoveExercise(event) {
        const card = event.currentTarget.closest('[data-exercise-card]');
        this.openDeleteExerciseModal(card, event.currentTarget);
    }

    openDeleteExerciseModal(card, trigger) {
        this.pendingDeleteCard = card;
        this.lastFocus = trigger;

        const name = card.dataset.exerciseName || '';
        const setCount = card.querySelectorAll('[data-set-row]').length;
        const setsText = this.formatPolishSetsCount(setCount);

        this.deleteDescriptionTarget.textContent = this.deleteDescriptionValue
            .replace('%name%', name)
            .replace('%sets%', setsText);

        this.deleteOverlayTarget.hidden = false;
        this.deleteModalTarget.setAttribute('open', '');
        const cancelBtn = this.deleteModalTarget.querySelector('button[data-action*="cancelRemoveExercise"]');
        if (cancelBtn) {
            cancelBtn.focus();
        }
    }

    cancelRemoveExercise() {
        this.pendingDeleteCard = null;
        this.deleteOverlayTarget.hidden = true;
        this.deleteModalTarget.removeAttribute('open');
        this.restoreFocus();
    }

    confirmRemoveExercise() {
        if (this.pendingDeleteCard) {
            this.pendingDeleteCard.remove();
            this.pendingDeleteCard = null;
            this.reindexAll();
            this.dispatchChanged();
        }

        this.deleteOverlayTarget.hidden = true;
        this.deleteModalTarget.removeAttribute('open');
        this.restoreFocus();
    }

    handleBasicFieldInput(event) {
        this.validateBasicField(event.currentTarget);
        this.dispatchChanged();
    }

    handleSetInput(event) {
        const input = event.currentTarget;
        input.classList.remove('workout-input--autofilled');

        const row = input.closest('[data-set-row]');
        const stillAutofilled = row.querySelector('.workout-input--autofilled');
        if (!stillAutofilled) {
            const note = row.querySelector('[data-autofill-note]');
            if (note) {
                note.remove();
            }
        }

        const hardError = this.validateSingleInput(input);
        if (!hardError) {
            this.evaluateUnusualWarning(input);
        } else {
            this.clearUnusualWarning(input);
        }

        this.dispatchChanged();
    }

    confirmWarning(event) {
        const box = event.currentTarget.closest('[data-unusual-warning]');
        if (!box) {
            return;
        }

        const inputId = box.dataset.warningFor;
        const input = document.getElementById(inputId);
        const currentValue = input ? input.value.trim() : (box.dataset.warningValue || '');

        this.confirmedWarnings.set(inputId, currentValue);
        if (input) {
            input.classList.remove('workout-input--warning');
        }

        box.classList.add('workout-warning-box--confirmed');
        box.dataset.confirmed = 'true';
        box.innerHTML = `<p class="workout-warning-text">${this.escapeHtml(this.warningConfirmedStateValue)}</p>`;
    }

    focusWarningInput(event) {
        const box = event.currentTarget.closest('[data-unusual-warning]');
        if (!box) {
            return;
        }

        const field = box.dataset.unusualWarning;
        const row = box.closest('[data-set-row]');
        const input = (box.dataset.warningFor ? document.getElementById(box.dataset.warningFor) : null)
            || (row && field ? row.querySelector(`input[data-set-field="${field}"]`) : null);

        if (!input) {
            return;
        }

        this.confirmedWarnings.delete(input.id);
        input.value = '';
        this.clearUnusualWarning(input);
        this.dispatchChanged();

        input.scrollIntoView({ behavior: 'smooth', block: 'center' });
        window.requestAnimationFrame(() => {
            input.focus();
        });
    }

    handleSubmit(event) {
        const errors = this.validateAllInputs();
        if (errors.length > 0) {
            event.preventDefault();
            this.renderErrorSummary(errors);
            this.errorSummaryTarget.focus();
            return;
        }

        this.renderErrorSummary([]);

        // Jeśli użytkownik kliknął serwerowy przycisk potwierdzający nietypowe wartości, nie blokuj.
        if (event.submitter instanceof HTMLButtonElement && event.submitter.name === 'confirm_unusual') {
            return;
        }

        const unconfirmedBox = this.findFirstUnconfirmedWarning();
        if (unconfirmedBox) {
            event.preventDefault();
            unconfirmedBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            const confirmBtn = unconfirmedBox.querySelector('button[data-action*="confirmWarning"]');
            if (confirmBtn) {
                confirmBtn.focus();
            }
            return;
        }

        // Wszystkie nietypowe wartości zostały potwierdzone przez użytkownika -> pozwól zapisać (BUŻ-2).
        if (this.hasConfirmUnusualInputTarget) {
            this.confirmUnusualInputTarget.value = '1';
        }
    }

    handleBackdropClick(event) {
        if (event.target === this.pickerOverlayTarget) {
            this.closePicker();
        } else if (event.target === this.deleteOverlayTarget) {
            this.cancelRemoveExercise();
        }
    }

    handleEscape(event) {
        if (!this.deleteOverlayTarget.hidden) {
            event.preventDefault();
            this.cancelRemoveExercise();
        } else if (!this.pickerOverlayTarget.hidden) {
            event.preventDefault();
            this.closePicker();
        }
    }

    createSetRowElement(repsValue, weightValue, autofilled) {
        const group = document.createElement('div');
        group.className = 'workout-set-group';
        group.dataset.setRow = '';

        const autofillClass = autofilled ? 'workout-input--autofilled' : '';
        const autofillCaption = autofilled
            ? `<p class="workout-autofill-note" data-autofill-note>${this.escapeHtml(this.autofilledNoticeValue)}</p>`
            : '';

        group.innerHTML = `
            <div class="workout-set-row">
                <span class="workout-set-badge" data-set-number>1</span>
                <div class="workout-input-wrap">
                    <label class="sr-only"></label>
                    <input type="text" inputmode="numeric" class="${autofillClass}" data-set-field="repetitions"
                           data-action="input->workout-exercises#handleSetInput" required>
                    <span class="workout-input-unit" aria-hidden="true">${this.escapeHtml(this.unitRepsValue)}</span>
                </div>
                <div class="workout-input-wrap">
                    <label class="sr-only"></label>
                    <input type="text" inputmode="decimal" class="${autofillClass}" data-set-field="weight"
                           data-action="input->workout-exercises#handleSetInput" required>
                    <span class="workout-input-unit" aria-hidden="true">${this.escapeHtml(this.unitWeightValue)}</span>
                </div>
                <button class="workout-icon-btn workout-icon-btn--danger" type="button"
                        data-action="workout-exercises#removeSet">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 6h18M9 6V3h6v3m4 0-1 15H6L5 6m5 4v7m4-7v7"/>
                    </svg>
                </button>
            </div>
            <div class="workout-set-feedback" data-set-feedback>${autofillCaption}</div>
        `;

        group.querySelector('input[data-set-field="repetitions"]').value = repsValue;
        group.querySelector('input[data-set-field="weight"]').value = weightValue;

        return group;
    }

    reindexAll() {
        const cards = this.listTarget.querySelectorAll('[data-exercise-card]');
        this.emptyStateTarget.hidden = cards.length > 0;

        cards.forEach((card, eIdx) => {
            card.id = `workout-exercise-${eIdx}`;
            card.dataset.exerciseIndex = String(eIdx);

            const idInput = card.querySelector('input[data-field-name="exercise_id"]');
            if (idInput) {
                idInput.name = `exercises[${eIdx}][exercise_id]`;
            }

            const rows = card.querySelectorAll('[data-set-row]');
            rows.forEach((row, sIdx) => {
                const setNumber = sIdx + 1;
                const badge = row.querySelector('[data-set-number]');
                if (badge) {
                    badge.textContent = String(setNumber);
                }

                const repsInput = row.querySelector('input[data-set-field="repetitions"]');
                const repsId = `exercise-${eIdx}-set-${sIdx}-repetitions`;
                repsInput.id = repsId;
                repsInput.name = `exercises[${eIdx}][sets][${sIdx}][repetitions]`;
                const repsLabel = repsInput.closest('.workout-input-wrap').querySelector('label');
                if (repsLabel) {
                    repsLabel.setAttribute('for', repsId);
                    repsLabel.textContent = this.repsLabelValue.replace('%number%', String(setNumber));
                }

                const weightInput = row.querySelector('input[data-set-field="weight"]');
                const weightId = `exercise-${eIdx}-set-${sIdx}-weight`;
                weightInput.id = weightId;
                weightInput.name = `exercises[${eIdx}][sets][${sIdx}][weight]`;
                const weightLabel = weightInput.closest('.workout-input-wrap').querySelector('label');
                if (weightLabel) {
                    weightLabel.setAttribute('for', weightId);
                    weightLabel.textContent = this.weightLabelValue.replace('%number%', String(setNumber));
                }

                const repsWarn = row.querySelector('[data-unusual-warning="repetitions"]');
                if (repsWarn) {
                    repsWarn.dataset.warningFor = repsId;
                }
                const weightWarn = row.querySelector('[data-unusual-warning="weight"]');
                if (weightWarn) {
                    weightWarn.dataset.warningFor = weightId;
                }

                const removeSetBtn = row.querySelector('button[data-action*="removeSet"]');
                if (removeSetBtn) {
                    removeSetBtn.setAttribute('aria-label', `${this.removeSetAriaValue} ${setNumber}`);
                }
            });
        });
    }

    evaluateUnusualWarning(input) {
        const field = input.dataset.setField;
        const raw = input.value.trim();

        let isUnusual = false;
        let warningBody = '';

        if (field === 'repetitions' && /^\d+$/.test(raw)) {
            const reps = Number.parseInt(raw, 10);
            if (reps > UNUSUAL_REPS_LIMIT) {
                isUnusual = true;
                warningBody = this.warningRepsValue;
            }
        } else if (field === 'weight') {
            const normalized = raw.replace(/\s+/g, '').replace(',', '.');
            if (/^\d+(?:\.\d+)?$/.test(normalized)) {
                const weight = Number.parseFloat(normalized);
                if (weight > UNUSUAL_WEIGHT_LIMIT) {
                    isUnusual = true;
                    const suggested = (weight / 10).toFixed(1).replace('.', ',');
                    warningBody = this.warningWeightValue
                        .replace('%value%', raw)
                        .replace('%suggested%', suggested);
                }
            }
        }

        if (!isUnusual) {
            this.confirmedWarnings.delete(input.id);
            this.clearUnusualWarning(input);
            return null;
        }

        // Jeżeli użytkownik potwierdził dokładnie tę wartość, nie pokazuj ponownego ostrzeżenia.
        if (this.confirmedWarnings.get(input.id) === raw) {
            return null;
        }

        input.classList.add('workout-input--warning');

        const row = input.closest('[data-set-row]');
        const feedback = row.querySelector('[data-set-feedback]');
        let box = feedback.querySelector(`[data-unusual-warning="${field}"]`);

        if (!box) {
            box = document.createElement('div');
            box.className = 'workout-warning-box';
            box.setAttribute('role', 'status');
            box.dataset.unusualWarning = field;
            feedback.appendChild(box);
        }

        box.classList.remove('workout-warning-box--confirmed');
        delete box.dataset.confirmed;
        box.dataset.warningFor = input.id;
        box.dataset.warningValue = raw;
        box.innerHTML = `
            <p class="workout-warning-text">
                <strong>${this.escapeHtml(this.warningTitleValue)}</strong>
                ${this.escapeHtml(warningBody)}
            </p>
            <div class="workout-warning-actions">
                <button class="workout-btn workout-btn--sm" type="button" data-action="workout-exercises#confirmWarning">
                    ${this.escapeHtml(this.warningConfirmValue)}
                </button>
                <button class="workout-link-btn" type="button" data-action="workout-exercises#focusWarningInput">
                    ${this.escapeHtml(this.warningFixValue)}
                </button>
            </div>
        `;

        return box;
    }

    clearUnusualWarning(input) {
        input.classList.remove('workout-input--warning');
        const field = input.dataset.setField;
        const row = input.closest('[data-set-row]');
        const box = row ? row.querySelector(`[data-unusual-warning="${field}"]`) : null;
        if (box) {
            box.remove();
        }
    }

    findFirstUnconfirmedWarning() {
        for (const input of this.listTarget.querySelectorAll('input[data-set-field]')) {
            const box = this.evaluateUnusualWarning(input);
            if (box && box.dataset.confirmed !== 'true') {
                return box;
            }
        }
        return null;
    }

    validateBasicField(input) {
        const fieldName = input.name;
        const raw = input.value.trim();
        let errorMsg = '';

        if (fieldName === 'name' && raw === '') {
            errorMsg = this.errorNameRequiredValue;
        } else if (fieldName === 'date' && raw === '') {
            errorMsg = this.errorDateRequiredValue;
        }

        const errorContainer = this.element.querySelector(`[data-basic-error="${fieldName}"]`);
        if (errorMsg) {
            input.setAttribute('aria-invalid', 'true');
            if (errorContainer) {
                errorContainer.innerHTML = `<p class="ui-field-error" id="${input.id}-error">${this.escapeHtml(errorMsg)}</p>`;
            }
            return {
                target: input.id,
                label: fieldName === 'name' ? this.fieldNameLabelValue : this.fieldDateLabelValue,
                message: this.summaryFieldRequiredValue,
            };
        }

        input.removeAttribute('aria-invalid');
        if (errorContainer) {
            errorContainer.innerHTML = '';
        }

        return null;
    }

    validateSingleInput(input) {
        const field = input.dataset.setField;
        const raw = input.value.trim();
        let errorMsg = '';
        let summaryMsg = '';

        if (field === 'repetitions') {
            if (raw === '') {
                errorMsg = this.errorRepsRequiredValue;
                summaryMsg = this.summaryRepsMissingValue;
            } else if (!/^-?\d+$/.test(raw)) {
                errorMsg = this.errorRepsInvalidValue;
                summaryMsg = this.errorRepsInvalidValue;
            } else if (Number.parseInt(raw, 10) < 0) {
                errorMsg = this.errorRepsNegativeValue;
                summaryMsg = this.summaryRepsNegativeValue;
            }
        } else if (field === 'weight') {
            const normalized = raw.replace(/\s+/g, '').replace(',', '.');
            if (raw === '') {
                errorMsg = this.errorWeightRequiredValue;
                summaryMsg = this.summaryWeightMissingValue;
            } else if (!/^-?\d+(?:\.\d+)?$/.test(normalized)) {
                errorMsg = this.errorWeightInvalidValue;
                summaryMsg = this.errorWeightInvalidValue;
            } else if (Number.parseFloat(normalized) < 0) {
                errorMsg = this.errorWeightNegativeValue;
                summaryMsg = this.summaryWeightNegativeValue;
            }
        }

        const row = input.closest('[data-set-row]');
        const feedback = row.querySelector('[data-set-feedback]');
        const errorId = `${input.id}-error`;
        const existingError = feedback.querySelector(`#${CSS.escape(errorId)}`);

        if (errorMsg) {
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', errorId);
            if (existingError) {
                existingError.textContent = errorMsg;
            } else {
                const p = document.createElement('p');
                p.className = 'ui-field-error';
                p.id = errorId;
                p.textContent = errorMsg;
                feedback.appendChild(p);
            }
        } else {
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
            if (existingError) {
                existingError.remove();
            }
        }

        return errorMsg ? { target: input.id, summaryMsg } : null;
    }

    validateAllInputs() {
        const errors = [];

        if (this.hasNameInputTarget) {
            const nameErr = this.validateBasicField(this.nameInputTarget);
            if (nameErr) {
                errors.push(nameErr);
            }
        }

        if (this.hasDateInputTarget) {
            const dateErr = this.validateBasicField(this.dateInputTarget);
            if (dateErr) {
                errors.push(dateErr);
            }
        }

        for (const card of this.listTarget.querySelectorAll('[data-exercise-card]')) {
            const exerciseName = card.dataset.exerciseName || '';
            const rows = card.querySelectorAll('[data-set-row]');

            rows.forEach((row, sIdx) => {
                for (const input of row.querySelectorAll('input[data-set-field]')) {
                    const result = this.validateSingleInput(input);
                    if (result) {
                        const label = this.summaryExerciseSetValue
                            .replace('%exercise%', exerciseName)
                            .replace('%set%', String(sIdx + 1));
                        errors.push({
                            target: result.target,
                            label,
                            message: result.summaryMsg,
                        });
                    }
                }
            });
        }

        return errors;
    }

    renderErrorSummary(errors) {
        if (errors.length === 0) {
            this.errorSummaryTarget.hidden = true;
            this.errorSummaryListTarget.innerHTML = '';
            if (this.hasStatusAreaTarget) {
                this.statusAreaTarget.innerHTML = '';
            }
            return;
        }

        const count = errors.length;
        this.errorSummaryTitleTarget.textContent = this.formatPolishPlural(
            count,
            this.summaryHeadingOneValue,
            this.summaryHeadingFewValue,
            this.summaryHeadingManyValue
        );

        this.errorSummaryListTarget.innerHTML = '';
        for (const err of errors) {
            const li = document.createElement('li');
            const a = document.createElement('a');
            a.href = `#${err.target}`;
            a.textContent = err.label;
            li.appendChild(a);
            li.appendChild(document.createTextNode(` – ${err.message}`));
            this.errorSummaryListTarget.appendChild(li);
        }

        this.errorSummaryTarget.hidden = false;

        if (this.hasStatusAreaTarget) {
            const badgeText = this.formatPolishPlural(
                count,
                this.summaryBadgeOneValue,
                this.summaryBadgeFewValue,
                this.summaryBadgeManyValue
            );
            this.statusAreaTarget.innerHTML = `<span class="workout-status-pill workout-status-pill--error">${this.escapeHtml(badgeText)}</span>`;
        }
    }

    formatPolishSetsCount(count) {
        return this.formatPolishPlural(count, this.setsOneValue, this.setsFewValue, this.setsManyValue);
    }

    formatPolishPlural(count, one, few, many) {
        const mod10 = count % 10;
        const mod100 = count % 100;
        if (count === 1) {
            return one.replace('%count%', String(count));
        }
        if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) {
            return few.replace('%count%', String(count));
        }
        return many.replace('%count%', String(count));
    }

    dispatchChanged() {
        this.element.dispatchEvent(new CustomEvent('workout:changed', { bubbles: true }));
    }

    restoreFocus() {
        if (this.lastFocus && typeof this.lastFocus.focus === 'function') {
            this.lastFocus.focus();
            this.lastFocus = null;
        }
    }

    escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
}

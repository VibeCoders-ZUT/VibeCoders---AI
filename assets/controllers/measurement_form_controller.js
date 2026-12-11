import { Controller } from '@hotwired/stimulus';

const MIN_TYPICAL_WEIGHT = 30;
const MAX_TYPICAL_WEIGHT = 250;
const MAX_TYPICAL_DELTA = 5;

// Kontroler Stimulus dla formularza pomiarów ciała: walidacja > 0 i ostrzeżenia o nietypowej masie (4.3.1, BUŻ-2).
export default class extends Controller {
    static targets = [
        'dateInput',
        'weightInput',
        'weightWarningBox',
        'confirmUnusualInput',
        'errorSummary',
        'errorSummaryText',
    ];

    static values = {
        previousWeight: String,
        previousDate: String,
        errorDateRequired: String,
        errorInvalidNumber: String,
        errorNegative: String,
        errorMustBePositive: String,
        errorAtLeastOne: String,
        summaryOne: String,
        summaryFew: String,
        summaryMany: String,
        warningTitle: String,
        warningLow: String,
        warningHigh: String,
        warningDeltaUp: String,
        warningDeltaDown: String,
        warningConfirm: String,
        warningFix: String,
        warningConfirmed: String,
    };

    connect() {
        this.confirmedWeightValue = null;
    }

    handleDateInput() {
        this.validateDate();
    }

    handleNumericInput(event) {
        const input = event.currentTarget;
        const field = input.dataset.measurementNumeric;
        const error = this.validateNumericField(input);

        if (field === 'weight') {
            if (!error) {
                this.evaluateWeightWarnings(input);
            } else {
                this.clearWeightWarnings();
            }
        }
    }

    confirmWeightWarning() {
        if (!this.hasWeightInputTarget) {
            return;
        }
        this.confirmedWeightValue = this.weightInputTarget.value.trim();
        this.weightInputTarget.classList.remove('measure-input--warning');

        if (this.hasWeightWarningBoxTarget) {
            this.weightWarningBoxTarget.innerHTML = `
                <div class="measure-warning-box measure-warning-box--confirmed" role="status" data-confirmed="true">
                    <p class="measure-warning-text">${this.escapeHtml(this.warningConfirmedValue)}</p>
                </div>
            `;
        }
    }

    fixWeightWarning() {
        if (!this.hasWeightInputTarget) {
            return;
        }
        this.confirmedWeightValue = null;
        this.weightInputTarget.value = '';
        this.clearWeightWarnings();
        this.weightInputTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
        window.requestAnimationFrame(() => {
            this.weightInputTarget.focus();
        });
    }

    handleSubmit(event) {
        const errorCount = this.validateAll();
        if (errorCount > 0) {
            event.preventDefault();
            this.errorSummaryTarget.focus();
            return;
        }

        if (event.submitter instanceof HTMLButtonElement && event.submitter.name === 'confirm_unusual') {
            return;
        }

        if (this.hasWeightInputTarget) {
            const hasUnconfirmed = this.evaluateWeightWarnings(this.weightInputTarget);
            if (hasUnconfirmed) {
                event.preventDefault();
                this.weightWarningBoxTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
                const confirmBtn = this.weightWarningBoxTarget.querySelector('button[data-action*="confirmWeightWarning"]');
                if (confirmBtn) {
                    confirmBtn.focus();
                }
                return;
            }
        }

        if (this.hasConfirmUnusualInputTarget) {
            this.confirmUnusualInputTarget.value = '1';
        }
    }

    validateDate() {
        const input = this.dateInputTarget;
        const empty = input.value.trim() === '';
        this.renderFieldError('date', input, empty ? this.errorDateRequiredValue : '');
        return empty;
    }

    validateNumericField(input) {
        const field = input.dataset.measurementNumeric;
        const raw = input.value.trim();

        if (raw === '') {
            this.renderFieldError(field, input, '');
            return null;
        }

        const normalized = raw.replace(/\s+/g, '').replace(',', '.');
        let errorMessage = '';

        if (!/^-?\d+(?:\.\d+)?$/.test(normalized)) {
            errorMessage = this.errorInvalidNumberValue;
        } else {
            const parsed = Number.parseFloat(normalized);
            if (parsed < 0) {
                errorMessage = this.errorNegativeValue;
            } else if (parsed <= 0) {
                errorMessage = this.errorMustBePositiveValue;
            }
        }

        this.renderFieldError(field, input, errorMessage);
        return errorMessage || null;
    }

    validateAll() {
        let count = 0;
        if (this.validateDate()) {
            count += 1;
        }

        let hasAnyValue = false;
        for (const input of this.element.querySelectorAll('input[data-measurement-numeric]')) {
            if (input.value.trim() !== '') {
                hasAnyValue = true;
            }
            if (this.validateNumericField(input)) {
                count += 1;
            }
        }

        if (!hasAnyValue) {
            this.errorSummaryTextTarget.textContent = this.errorAtLeastOneValue;
            this.errorSummaryTarget.hidden = false;
            return count + 1;
        }

        if (count > 0) {
            this.errorSummaryTextTarget.textContent = this.formatPolishPlural(
                count,
                this.summaryOneValue,
                this.summaryFewValue,
                this.summaryManyValue
            );
            this.errorSummaryTarget.hidden = false;
            return count;
        }

        this.errorSummaryTarget.hidden = true;
        return 0;
    }

    evaluateWeightWarnings(input) {
        const raw = input.value.trim();
        if (raw === '') {
            this.confirmedWeightValue = null;
            this.clearWeightWarnings();
            return false;
        }

        const normalized = raw.replace(/\s+/g, '').replace(',', '.');
        if (!/^\d+(?:\.\d+)?$/.test(normalized)) {
            this.clearWeightWarnings();
            return false;
        }

        const weight = Number.parseFloat(normalized);
        if (weight <= 0) {
            this.clearWeightWarnings();
            return false;
        }

        const messages = [];
        if (weight < MIN_TYPICAL_WEIGHT) {
            messages.push(this.warningLowValue.replace('%value%', this.formatDecimal(weight)));
        } else if (weight > MAX_TYPICAL_WEIGHT) {
            messages.push(this.warningHighValue.replace('%value%', this.formatDecimal(weight)));
        }

        if (this.previousWeightValue !== '') {
            const prevWeight = Number.parseFloat(this.previousWeightValue);
            if (!Number.isNaN(prevWeight)) {
                const delta = Math.round((weight - prevWeight) * 100) / 100;
                const absDelta = Math.abs(delta);
                if (absDelta > MAX_TYPICAL_DELTA) {
                    const template = delta > 0 ? this.warningDeltaUpValue : this.warningDeltaDownValue;
                    messages.push(
                        template
                            .replace('%delta%', this.formatDecimal(absDelta))
                            .replace('%previous%', this.formatDecimal(prevWeight))
                            .replace('%previous_date%', this.previousDateValue)
                    );
                }
            }
        }

        if (messages.length === 0) {
            this.confirmedWeightValue = null;
            this.clearWeightWarnings();
            return false;
        }

        if (this.confirmedWeightValue === raw) {
            return false;
        }

        input.classList.add('measure-input--warning');

        const paragraphs = messages
            .map(
                (msg) =>
                    `<p class="measure-warning-text"><strong>${this.escapeHtml(this.warningTitleValue)}</strong> ${this.escapeHtml(msg)}</p>`
            )
            .join('');

        this.weightWarningBoxTarget.innerHTML = `
            <div class="measure-warning-box" role="status" data-weight-warning-card>
                ${paragraphs}
                <div class="measure-warning-actions">
                    <button class="workout-btn workout-btn--sm" type="button" data-action="measurement-form#confirmWeightWarning">
                        ${this.escapeHtml(this.warningConfirmValue)}
                    </button>
                    <button class="workout-link-btn" type="button" data-action="measurement-form#fixWeightWarning">
                        ${this.escapeHtml(this.warningFixValue)}
                    </button>
                </div>
            </div>
        `;

        return true;
    }

    clearWeightWarnings() {
        if (this.hasWeightInputTarget) {
            this.weightInputTarget.classList.remove('measure-input--warning');
        }
        if (this.hasWeightWarningBoxTarget) {
            this.weightWarningBoxTarget.innerHTML = '';
        }
    }

    renderFieldError(field, input, message) {
        const container = this.element.querySelector(`[data-field-error="${field}"]`);
        if (message) {
            input.setAttribute('aria-invalid', 'true');
            if (container) {
                container.innerHTML = `<p class="ui-field-error" id="${input.id}-error">${this.escapeHtml(message)}</p>`;
            }
        } else {
            input.removeAttribute('aria-invalid');
            if (container) {
                container.innerHTML = '';
            }
        }
    }

    formatDecimal(value) {
        return Number(value.toFixed(2)).toString().replace('.', ',');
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

    escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
}

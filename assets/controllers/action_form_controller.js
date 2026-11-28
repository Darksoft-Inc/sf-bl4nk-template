import { Controller } from '@hotwired/stimulus';

/**
 * @value previewUrl  Fragment endpoint that re-renders the popup form with the entered values.
 * @value delay       Debounce in milliseconds between the last field change and the round trip.
 * @target fragment   The element whose content the fragment response replaces.
 * @action refresh    Round-trips the current form values and swaps the fragment.
 */
export default class extends Controller {
    static targets = ['fragment'];
    static values = {
        previewUrl: String,
        delay: { type: Number, default: 300 },
    };

    #timeout;

    disconnect() {
        clearTimeout(this.#timeout);
    }

    refresh() {
        clearTimeout(this.#timeout);
        this.#timeout = setTimeout(() => this.#refresh(), this.delayValue);
    }

    async #refresh() {
        const form = this.fragmentTarget.querySelector('form');
        if (!form) {
            return;
        }

        const response = await fetch(this.previewUrlValue, {
            method: 'post',
            body: new FormData(form),
        });

        if (!response.ok) {
            return;
        }

        this.fragmentTarget.innerHTML = await response.text();
    }
}

// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Turns the country select and the number input of a phone field into one control.
 *
 * The select element stays in the form and holds the submitted value, so the field works without JavaScript too.
 *
 * @module     profilefield_phone/form
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import {render} from 'core/templates';

const RETRY_DELAY = 500;
const MAX_ATTEMPTS = 20;

const SELECTORS = {
    ACTIVE: '.profilefield-phone-country.active',
    COUNTRY: '.profilefield-phone-country',
    DROPDOWN: '[data-region="countries-dropdown"]',
    EMPTY: '[data-region="no-countries"]',
    PICKER: '[data-region="phone-country-picker"]',
    SEARCH: '[data-region="countries-search"]',
    SELECTEDCODE: '[data-region="selected-code"]',
    SELECTEDFLAG: '[data-region="selected-flag"]',
    SELECTEDNAME: '[data-region="selected-name"]',
    TOGGLE: '[data-action="toggle-countries"]',
};

/**
 * Lower case text without accents, to be compared in the search.
 *
 * @param {String} text
 * @returns {String}
 */
const normalise = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

/**
 * Address of the flag of a country.
 *
 * @param {String} country alpha2 code
 * @returns {String}
 */
const flagUrl = (country) => window.M.util.image_url('flags/' + country.toLowerCase(), 'profilefield_phone');

class PhoneField {
    /**
     * @param {HTMLSelectElement} select The country select.
     * @param {HTMLInputElement} input The number input.
     * @param {Boolean} flags Show the flags.
     */
    constructor(select, input, flags) {
        this.select = select;
        this.input = input;
        this.flags = flags;
    }

    /**
     * Build the control.
     */
    async create() {
        const countries = Array.from(this.select.options).filter(option => option.value).map(option => {
            const name = option.text.replace(/\s*\(\+\d+\)\s*$/, '');
            return {
                value: option.value,
                name: name,
                code: option.dataset.code,
                search: normalise(`${name} ${option.value} +${option.dataset.code}`),
                flagurl: this.flags ? flagUrl(option.value) : '',
            };
        });

        const html = await render('profilefield_phone/countrypicker', {
            id: this.select.id,
            flags: this.flags,
            countries: countries,
        });

        this.select.insertAdjacentHTML('afterend', html);
        this.picker = this.select.parentElement.querySelector(SELECTORS.PICKER);
        this.toggle = this.picker.querySelector(SELECTORS.TOGGLE);
        this.dropdown = this.picker.querySelector(SELECTORS.DROPDOWN);
        this.search = this.picker.querySelector(SELECTORS.SEARCH);
        this.items = Array.from(this.picker.querySelectorAll(SELECTORS.COUNTRY));

        // The label and the form errors move the focus to the select, so pass it to the visible button.
        this.select.classList.add('profilefield-phone-select');
        this.select.tabIndex = -1;
        this.select.setAttribute('aria-hidden', 'true');
        this.select.addEventListener('focus', () => this.toggle.focus());

        let container = this.select.parentElement;
        while (!container.contains(this.input)) {
            container = container.parentElement;
        }
        // These classes put the number in another line in the small screens.
        container.classList.remove('d-flex', 'flex-wrap', 'align-items-center');
        // The group separator is a non-breaking space, which leaves a gap between the two parts.
        Array.from(container.childNodes)
            .filter(node => node.nodeType === Node.TEXT_NODE)
            .forEach(node => node.remove());
        container.classList.add('profilefield-phone-control');

        this.registerEvents();
        this.refresh();
    }

    /**
     * Register the event listeners.
     */
    registerEvents() {
        this.select.addEventListener('change', () => this.refresh());
        this.input.addEventListener('change', () => this.readCallingCode());

        this.toggle.addEventListener('click', () => this.setOpen(this.dropdown.hidden));
        this.toggle.addEventListener('keydown', e => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                this.setOpen(true);
            }
        });

        this.search.addEventListener('input', () => this.filter());
        this.search.addEventListener('keydown', e => this.handleKey(e));

        // Keep the focus in the search input while using the mouse.
        this.dropdown.addEventListener('mousedown', e => {
            if (e.target !== this.search) {
                e.preventDefault();
            }
        });
        this.dropdown.addEventListener('click', e => {
            const item = e.target.closest(SELECTORS.COUNTRY);
            if (item) {
                this.choose(item);
            }
        });
        this.picker.addEventListener('focusout', e => {
            if (!this.picker.contains(e.relatedTarget)) {
                this.setOpen(false);
            }
        });
        document.addEventListener('click', e => {
            if (!this.picker.contains(e.target)) {
                this.setOpen(false);
            }
        });
    }

    /**
     * Show the selected country.
     */
    refresh() {
        const option = this.select.selectedOptions[0];
        const country = option ? option.value : '';

        this.picker.querySelector(SELECTORS.SELECTEDCODE).textContent = country ? `+${option.dataset.code}` : '+';
        this.picker.querySelector(SELECTORS.SELECTEDNAME).textContent = option ? option.text : '';
        this.toggle.title = option ? option.text : '';
        this.input.placeholder = country ? option.dataset.example : '';

        const flag = this.picker.querySelector(SELECTORS.SELECTEDFLAG);
        if (flag) {
            flag.hidden = !country;
            if (country) {
                flag.src = flagUrl(country);
            }
        }

        this.items.forEach(item => item.setAttribute('aria-selected', item.dataset.value === country ? 'true' : 'false'));
    }

    /**
     * Open or close the list.
     *
     * @param {Boolean} open
     */
    setOpen(open) {
        if (open === !this.dropdown.hidden) {
            return;
        }

        this.dropdown.hidden = !open;
        this.toggle.setAttribute('aria-expanded', open ? 'true' : 'false');

        if (open) {
            this.search.value = '';
            this.filter();
            this.search.focus();
        }
    }

    /**
     * Show only the countries matching the search text.
     */
    filter() {
        const text = normalise(this.search.value).replace(/^00/, '+');
        this.items.forEach(item => {
            item.hidden = !item.dataset.search.includes(text);
        });

        const visible = this.items.filter(item => !item.hidden);
        this.picker.querySelector(SELECTORS.EMPTY).hidden = visible.length > 0;

        // A country starting with the text is better than another one containing it.
        const best = text === ''
            ? visible.find(item => item.dataset.value === this.select.value)
            : visible.find(item => item.dataset.search.startsWith(text));
        this.setActive(best || visible[0]);
    }

    /**
     * Mark the item to be chosen by the enter key.
     *
     * @param {HTMLElement|undefined} item
     */
    setActive(item) {
        const old = this.picker.querySelector(SELECTORS.ACTIVE);
        if (old) {
            old.classList.remove('active');
        }

        if (!item) {
            this.search.removeAttribute('aria-activedescendant');
            return;
        }

        item.classList.add('active');
        this.search.setAttribute('aria-activedescendant', item.id);

        // Not scrollIntoView, which scrolls the page too.
        const list = item.parentElement;
        if (item.offsetTop < list.scrollTop) {
            list.scrollTop = item.offsetTop;
        } else if (item.offsetTop + item.offsetHeight > list.scrollTop + list.clientHeight) {
            list.scrollTop = item.offsetTop + item.offsetHeight - list.clientHeight;
        }
    }

    /**
     * Keyboard navigation from the search input.
     *
     * @param {KeyboardEvent} e
     */
    handleKey(e) {
        const visible = this.items.filter(item => !item.hidden);
        const current = visible.indexOf(this.picker.querySelector(SELECTORS.ACTIVE));

        switch (e.key) {
            case 'ArrowDown':
                e.preventDefault();
                this.setActive(visible[(current + 1) % visible.length]);
                break;
            case 'ArrowUp':
                e.preventDefault();
                this.setActive(visible[(current <= 0 ? visible.length : current) - 1]);
                break;
            case 'Enter':
                // Never submit the form from here.
                e.preventDefault();
                if (visible[current]) {
                    this.choose(visible[current]);
                }
                break;
            case 'Escape':
                e.preventDefault();
                // Do not close the modal containing the form.
                e.stopPropagation();
                this.setOpen(false);
                this.toggle.focus();
                break;
        }
    }

    /**
     * Choose a country from the list.
     *
     * @param {HTMLElement} item
     */
    choose(item) {
        this.setCountry(item.dataset.value);
        this.setOpen(false);
        this.input.focus();
    }

    /**
     * Change the submitted country.
     *
     * @param {String} country
     */
    setCountry(country) {
        if (this.select.value !== country) {
            this.select.value = country;
            this.select.dispatchEvent(new Event('change', {bubbles: true}));
        }
    }

    /**
     * If the number is typed or pasted with its calling code, select the country and keep the rest of the number.
     */
    readCallingCode() {
        const match = this.input.value.trim().match(/^(?:\+|00)[\s()-]*([1-9][\d\s().-]*)$/);
        if (!match) {
            return;
        }

        const digits = match[1].replace(/\D/g, '');
        const options = Array.from(this.select.options)
            .filter(option => option.value && digits.startsWith(option.dataset.code));
        const option = options.find(option => option.selected) || options.find(option => option.dataset.main === '1');
        if (!option) {
            return;
        }

        this.setCountry(option.value);
        this.input.value = digits.slice(option.dataset.code.length);
    }
}

/**
 * Wait for the elements, as the scripts may run before the form is added to the page (e.g. in modals).
 *
 * @param {String} name The phone element name.
 * @param {String} formid The mform id contains the element.
 * @returns {Promise<Array>} The select and the input, or empty array.
 */
const findElements = async(name, formid) => {
    for (let attempt = 0; attempt < MAX_ATTEMPTS; attempt++) {
        const form = document.getElementById(formid);
        const input = form && form.querySelector(`input[name="${name}[number]"]`);
        if (input) {
            // There is no select if the country is locked.
            const select = form.querySelector(`select[name="${name}[code]"]`);
            return select && input.type !== 'hidden' ? [select, input] : [];
        }
        await new Promise(resolve => setTimeout(resolve, RETRY_DELAY));
    }

    return [];
};

/**
 * Initialise a phone field.
 *
 * @param {String} name The phone element name.
 * @param {String} formid The mform id contains the element.
 * @param {Boolean} flags Show the flags of the countries.
 */
export const init = async(name, formid, flags = false) => {
    const pending = new Pending('profilefield_phone/form:init');

    try {
        const [select, input] = await findElements(name, formid);
        if (select && !select.dataset.phoneReady) {
            select.dataset.phoneReady = '1';
            await new PhoneField(select, input, flags).create();
        }
    } catch (error) {
        Notification.exception(error);
    }

    pending.resolve();
};

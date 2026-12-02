<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Support;

class Visibility
{
    /**
     * A JS isDisplayed(element) function following WebDriver's displayedness rules, which Dusk's assertions rely on.
     *
     * Unlike Playwright's own visibility check, it treats elements clipped by an overflow ancestor
     * (e.g. a collapsed accordion) and elements with an ancestor at zero opacity as hidden.
     *
     * @see https://w3c.github.io/webdriver/#element-displayedness
     */
    public const IS_DISPLAYED = <<<'JS'
        function isDisplayed(el) {
            if (el.tagName === 'OPTION' || el.tagName === 'OPTGROUP') {
                const select = el.closest('select');

                return select !== null && isDisplayed(select);
            }

            if (! el.checkVisibility({ opacityProperty: true, visibilityProperty: true })) {
                return false;
            }

            const hasSize = (node) => {
                const rect = node.getBoundingClientRect();

                return (rect.width > 0 && rect.height > 0) || Array.from(node.children).some(hasSize);
            };

            if (! hasSize(el)) {
                return false;
            }

            const rect = el.getBoundingClientRect();
            let position = getComputedStyle(el).position;

            for (let ancestor = el.parentElement; ancestor && position !== 'fixed'; ancestor = ancestor.parentElement) {
                const style = getComputedStyle(ancestor);

                // Absolutely positioned elements escape the overflow of ancestors that aren't positioned.
                if (position === 'absolute' && style.position === 'static') {
                    continue;
                }

                position = style.position;

                // Only clipping hides an element, as scrollable ancestors can still scroll it into view.
                const box = ancestor.getBoundingClientRect();
                const clips = (overflow) => overflow === 'hidden' || overflow === 'clip';

                if (clips(style.overflowX) && (rect.right <= box.left || rect.left >= box.right)) {
                    return false;
                }

                if (clips(style.overflowY) && (rect.bottom <= box.top || rect.top >= box.bottom)) {
                    return false;
                }
            }

            return true;
        }
        JS;
}

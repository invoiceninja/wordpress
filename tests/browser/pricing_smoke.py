"""Browser smoke test of the Pricing Table's clickable plans, run inside the Playwright image.

Usage (from tests/flows): BROWSER=1 python3 run.py plans_open_from_anywhere
Inside the container: python pricing_smoke.py <base> <cards path> <plans table path>
"""
import re
import sys

from playwright.sync_api import sync_playwright, expect

base, cards, table = sys.argv[1:4]
errors = []


def went(page, act):
    """Where a click leads, without going there."""
    with page.expect_request(lambda r: r.is_navigation_request()) as request:
        act()
    return request.value.url


with sync_playwright() as p:
    browser = p.chromium.launch()
    context = browser.new_context()
    context.route(re.compile(r'invoiceninja=subscribe|community\.test'), lambda route: route.fulfill(status=204))  # No content: the browser stays on the page.
    page = context.new_page()
    page.on('pageerror', lambda e: errors.append(str(e)))

    # Cards: the price, the name and the empty part of the card, all lead where the button does
    page.goto(base + cards)
    for part in ('.invoiceninja-plan__price', '.invoiceninja-plan__name', None):
        plan = page.locator('.invoiceninja-plan', has_text='Pro').first
        assert plan.evaluate('e => getComputedStyle(e).cursor') == 'pointer'
        url = went(page, lambda: plan.locator(part).first.click() if part else plan.click(position={'x': 6, 'y': 6}))
        assert 's=SUBM' in url, (part, url)
    # The button itself goes there once
    seen = []
    page.on('request', lambda r: seen.append(r.url) if r.is_navigation_request() else None)
    assert 's=SUBM' in went(page, lambda: page.locator('.invoiceninja-plan', has_text='Pro').first.locator('.invoiceninja-subscribe:visible').click())
    page.wait_for_timeout(300)
    assert len(seen) == 1, seen
    # A plan's own link, and the billing period that's showing
    assert went(page, lambda: page.locator('.invoiceninja-plan', has_text='Starter').locator('.invoiceninja-plan__price').click()).startswith('https://community.test/')
    page.get_by_role('button', name=re.compile('Yearly')).click()
    assert 's=SUBY' in went(page, lambda: page.locator('.invoiceninja-plan', has_text='Pro').locator('.invoiceninja-plan__price:visible').click())
    page.get_by_role('button', name=re.compile('Monthly')).click()
    # Ctrl or Cmd click opens a new tab
    before = len(seen)
    with context.expect_event('request', lambda r: 's=SUBM' in r.url):
        with context.expect_page() as opened:
            page.locator('.invoiceninja-plan', has_text='Pro').first.locator('.invoiceninja-plan__price').first.click(modifiers=['ControlOrMeta'])
    assert len(context.pages) == 2 and len(seen) == before, (len(context.pages), seen)
    opened.value.close()
    # Selecting text isn't a click, and the comparison table under the cards leads nowhere
    box = page.locator('.invoiceninja-plan', has_text='Pro').first.locator('.invoiceninja-plan__description').first.bounding_box()
    page.mouse.move(box['x'] + 2, box['y'] + box['height'] / 2)
    page.mouse.down()
    page.mouse.move(box['x'] + 60, box['y'] + box['height'] / 2, steps=5)
    page.mouse.up()
    assert page.evaluate('getSelection().toString()'), 'nothing was selected'
    page.wait_for_timeout(300)
    assert len(seen) == before, seen
    page.mouse.click(2, 2)
    expect(page.locator('.invoiceninja-pricing__compare .is-clickable')).to_have_count(0)
    # The button is still the only thing the keyboard reaches in a card
    assert page.locator('.invoiceninja-plan').first.locator('a:visible, button:visible, [tabindex]').count() == 1

    # Plans across the top of one table
    page.goto(base + table)
    assert 's=SUBM' in went(page, lambda: page.locator('.is-plans thead th', has_text='Pro').locator('.invoiceninja-plan__price:visible').click())
    page.get_by_role('button', name=re.compile('Yearly')).click()
    assert 's=SUBY' in went(page, lambda: page.locator('.is-plans thead th', has_text='Pro').locator('.invoiceninja-plan__price:visible').click())
    expect(page.locator('.is-plans thead .is-clickable')).to_have_count(2)

    assert not errors, errors
    browser.close()
print('browser smoke ok')

"""Browser smoke test of the store front end (store.js), run inside the Playwright image.

Usage (from tests/flows): BROWSER=1 python3 run.py browser
Inside the container: python store_smoke.py <base> <shop path> <checkout path> [buy_now]
"""
import json
import re
import sys
import urllib.request

from playwright.sync_api import sync_playwright, expect

base, shop, checkout_path = sys.argv[1], sys.argv[2], sys.argv[3]
buy_now = sys.argv[4:] == ['buy_now']
email = 'browser.buyer@example.com'
errors = []

with sync_playwright() as p:
    browser = p.chromium.launch()
    page = browser.new_page()
    # A wrong order link answers 404 by design; the browser logs that as a failed resource.
    page.on('console', lambda m: errors.append(m.text) if m.type == 'error' and 'Failed to load resource' not in m.text else None)
    page.on('pageerror', lambda e: errors.append(str(e)))

    if buy_now:
        # One click to the details (not the cart), in a theme that styles every text input
        page.goto(base + shop)
        page.locator('[data-invoiceninja-add="P1"] button').first.click()
        page.wait_for_url('**' + checkout_path + '*')
        expect(page.get_by_label('Email')).to_be_visible()
        page.add_style_tag(content='body input[type="text"] { background: #333 !important; border: 1px solid red !important; color: #333 !important; }')
        page.get_by_label('Email').fill('buy.now@example.com')
        page.get_by_label('First name').fill('Bo')
        page.get_by_label('Last name').fill('Now')
        page.get_by_role('button', name='Continue').click()
        field = page.get_by_label('6-digit code')
        expect(field).to_be_focused()
        assert field.evaluate('e => getComputedStyle(e).backgroundColor') == 'rgba(0, 0, 0, 0)', 'the theme covers the code'
        # Too few digits says so, and what was typed stays
        field.press_sequentially('12')
        page.get_by_role('button', name='Confirm and place order').click()
        expect(page.get_by_role('alert')).to_contain_text('Enter all 6 digits')
        expect(page.locator('.invoiceninja-otp__box').nth(1)).to_have_text('2')
        # Pasted the way the email shows it: "123 456"
        code = json.load(urllib.request.urlopen(base + '/wp-json/in-mock/v1/code?email=buy.now@example.com'))['code']
        field = page.get_by_label('6-digit code')
        field.fill('')
        field.evaluate('''(e, text) => { e.focus(); document.execCommand('insertText', false, text); }''', ' ' + code[:3] + ' ' + code[3:] + '\n')
        expect(page.get_by_text('Thanks. Your order is ready to pay.')).to_be_visible(timeout=20000)
        browser.close()
        assert not errors, errors
        print('browser smoke ok')
        sys.exit(0)

    page.goto(base + shop)
    page.locator('[data-invoiceninja-add="P1"] button').first.click()
    expect(page.locator('.invoiceninja-toast').first).to_contain_text('added to cart')

    page.goto(base + checkout_path)
    expect(page.get_by_role('heading', name='Your cart')).to_be_visible()
    expect(page.get_by_role('button', name='One fewer Widget')).to_be_disabled()  # Remove is the way to delete
    page.get_by_role('button', name='One more Widget').click()
    expect(page.locator('.invoiceninja-stepper__value').first).to_contain_text('2')
    # Remove, then Undo puts it back
    page.get_by_role('button', name='Remove Widget').click()
    page.get_by_role('button', name='Put Widget back in the cart').click()
    expect(page.locator('.invoiceninja-stepper__value').first).to_contain_text('2')
    expect(page.get_by_role('button', name='Put Widget back in the cart')).to_have_count(0)
    page.get_by_role('button', name=re.compile('^Checkout')).click()
    page.get_by_label('Email').fill(email)
    page.get_by_label('First name').fill('Bea')
    page.get_by_label('Last name').fill('Browser')
    page.get_by_role('button', name='Continue').click()
    expect(page.get_by_role('heading', name='Confirm your email')).to_be_visible()
    # A wrong code is cleared, with the reason under the boxes
    page.get_by_label('6-digit code').fill('000000')
    expect(page.get_by_role('alert')).to_be_visible(timeout=20000)
    expect(page.get_by_label('6-digit code')).to_have_value('')

    code = json.load(urllib.request.urlopen(base + '/wp-json/in-mock/v1/code?email=' + email))['code']
    assert code, 'no code emailed'
    page.get_by_label('6-digit code').fill(code)  # submits by itself at 6 digits
    expect(page.get_by_text('Thanks. Your order is ready to pay.')).to_be_visible(timeout=20000)
    pay = page.locator('a.invoiceninja-pay').first
    assert 'in.test/client/invoice/' in pay.get_attribute('href'), pay.get_attribute('href')
    expect(pay).to_contain_text('Pay $20.00')

    page.get_by_role('link', name='View your order').click()
    expect(page.get_by_role('heading', name='Your order is waiting for payment.')).to_be_visible()
    expect(page.get_by_role('button', name=re.compile('^Download invoice'))).to_be_visible()

    # Back on the checkout with an empty cart: the unpaid order is offered
    page.goto(base + checkout_path)
    expect(page.get_by_role('heading', name='is waiting for payment')).to_be_visible()

    # Find my order with a bad link
    page.goto(base + '/order-status/?order=WEB-XX-1#key=' + '0' * 32)
    expect(page.get_by_role('heading', name='Find my order')).to_be_visible()

    browser.close()

assert not errors, errors
print('browser smoke ok')

"""Browser smoke test of shop card popups and a quote form with collapsed categories, run
inside the Playwright image.

Usage (from tests/flows): BROWSER=1 python3 run.py browser
Inside the container: python catalog_smoke.py <base> <shop path> <form path>
"""
import re
import sys

from playwright.sync_api import sync_playwright, expect

base, shop, form_path = sys.argv[1:4]
errors = []

with sync_playwright() as p:
    browser = p.chromium.launch()
    context = browser.new_context()
    page = context.new_page()
    # A refused form answers 422 by design; the browser logs that as a failed resource.
    page.on('console', lambda m: errors.append(m.text) if m.type == 'error' and 'Failed to load resource' not in m.text else None)
    page.on('pageerror', lambda e: errors.append(str(e)))

    # The image, name, description and Learn more all open the popup, without leaving the shop
    page.goto(base + shop)
    card = page.locator('.invoiceninja-card', has_text='Widget').first
    popup = card.locator('dialog')
    name = card.locator('.invoiceninja-card__title a')
    more = card.locator('.invoiceninja-about__open')
    for opener, focus in ((card.locator('.invoiceninja-card__media'), name), (name, name), (card.locator('.invoiceninja-card__excerpt'), name), (more, more)):
        opener.click()
        expect(popup).to_be_visible()
        assert page.url == base + shop, page.url
        page.keyboard.press('Escape')
        expect(popup).to_be_hidden()
        expect(focus).to_be_focused()
    name.press('Enter')
    popup.get_by_role('button', name='Close').click()
    expect(popup).to_be_hidden()
    # A new tab still gets the product's own page
    with context.expect_page() as opened:
        name.click(modifiers=['ControlOrMeta'])
    opened.value.wait_for_load_state()
    assert shop not in opened.value.url, opened.value.url
    opened.value.close()
    expect(popup).to_be_hidden()
    # Learn more lights up with the pointer on any of them
    card.locator('.invoiceninja-card__excerpt').hover()
    assert more.evaluate('e => getComputedStyle(e).backgroundColor') != 'rgba(0, 0, 0, 0)', 'Learn more does not light up'

    # A small image: the text flows around and below it, and the popup stays in the middle
    card.locator('.invoiceninja-card__excerpt').evaluate("e => { e.textContent = 'word '.repeat(200); }")
    flow = card.evaluate('''c => {
        const range = document.createRange();
        range.selectNodeContents(c.querySelector('.invoiceninja-card__excerpt'));
        const lines = [...range.getClientRects()], image = c.querySelector('.invoiceninja-card__media').getBoundingClientRect();
        return {first: lines[0].left, last: lines[lines.length - 1].left, left: image.left, right: image.right, bottom: image.bottom, end: lines[lines.length - 1].top};
    }''')
    assert flow['first'] >= flow['right'] and abs(flow['last'] - flow['left']) < 2 and flow['end'] >= flow['bottom'], flow
    more.click()
    box = popup.bounding_box()
    assert abs(box['y'] + box['height'] / 2 - page.viewport_size['height'] / 2) < 2, box
    page.keyboard.press('Escape')

    # All the photos are in the popup, and a video stops when it closes
    more.click()
    thumbs = popup.locator('.invoiceninja-gallery__thumb')
    main = popup.locator('.invoiceninja-gallery__image')
    expect(thumbs).to_have_count(2)
    first = main.get_attribute('src')
    thumbs.nth(1).click()
    expect(thumbs.nth(1)).to_have_attribute('aria-pressed', 'true')
    assert main.get_attribute('src') != first, first
    assert main.evaluate('e => getComputedStyle(e).objectFit') == 'contain', 'photos are cropped'

    # The photo opens full size over the popup: arrows switch photos, a click shows the real size, Esc goes back
    thumbs.evaluate_all('''all => all.forEach((thumb, i) => {
        thumb.dataset.full = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="1080" height="2400"><rect width="1080" height="2400" fill="teal"/></svg>') + '#' + i;
        thumb.dataset.width = 1080;
        thumb.dataset.height = 2400;
    })''')
    enlarge = popup.get_by_role('button', name='Enlarge photo')
    enlarge.click()
    zoom = page.locator('dialog.invoiceninja-zoom')
    picture = zoom.locator('img')
    expect(zoom).to_be_visible()
    expect(picture).to_have_attribute('src', re.compile('#1$'))
    expect(zoom).to_have_attribute('aria-label', re.compile('photo 2 of 2$'))
    size, window = picture.bounding_box(), page.viewport_size
    assert size['height'] > main.bounding_box()['height'] * 1.5 and size['y'] >= 0 and size['y'] + size['height'] <= window['height'], (size, window)
    assert abs(size['width'] / size['height'] - 1080 / 2400) < 0.01, size
    page.keyboard.press('ArrowRight')
    expect(picture).to_have_attribute('src', re.compile('#0$'))
    expect(thumbs.nth(0)).to_have_attribute('aria-pressed', 'true')
    zoom.get_by_role('button', name='Previous photo').click()
    expect(picture).to_have_attribute('src', re.compile('#1$'))
    picture.click()
    assert picture.bounding_box()['width'] == 1080, picture.bounding_box()
    stage = zoom.locator('.invoiceninja-zoom__stage')
    assert stage.evaluate('e => { e.scrollTop = 9999; return e.scrollTop + e.clientHeight >= 2400; }'), 'the whole photo can be scrolled to'
    picture.click()
    assert picture.bounding_box()['height'] < window['height']
    page.keyboard.press('Escape')
    expect(zoom).to_be_hidden()
    expect(popup).to_be_visible()
    expect(enlarge).to_be_focused()
    enlarge.click()
    stage.click(position={'x': 100, 'y': 20})
    expect(zoom).to_be_hidden()
    expect(popup).to_be_visible()
    # On a phone it still fits, and the buttons stay on the screen
    page.set_viewport_size({'width': 375, 'height': 700})
    enlarge.click()
    size = picture.bounding_box()
    assert size['x'] >= 0 and size['x'] + size['width'] <= 375 and size['y'] + size['height'] <= 700, size
    zoom.get_by_role('button', name='Close').click()
    expect(popup).to_be_visible()
    page.set_viewport_size(window)

    popup.evaluate('''d => new Promise((done) => {
        const frame = document.createElement('iframe');
        frame.loading = 'lazy'; // As the players are: a lazy frame ignores its address while the popup is closed.
        frame.addEventListener('load', () => { frame.contentWindow.playing = true; done(); }, {once: true});
        frame.src = '/wp-includes/images/blank.gif';
        d.querySelector('.invoiceninja-about__text').append(frame);
    })''')
    page.keyboard.press('Escape')
    expect(popup).to_be_hidden()
    page.wait_for_function("() => !document.querySelector('dialog iframe').contentWindow.playing")

    # A collapsed category: an error opens it, and it counts what is chosen
    page.goto(base + form_path)
    form = page.locator('[data-invoiceninja-quote-form]')
    group = form.locator('details').first
    expect(group.locator('input').first).to_be_hidden()
    form.get_by_role('button', name='Send request').click()
    expect(form.get_by_role('alert')).to_be_visible(timeout=15000)
    form.get_by_role('alert').locator('a[href*="product"]').click()
    expect(group.locator('input').first).to_be_focused()
    send = form.get_by_role('button', name='Send request')
    before = send.evaluate('e => e.getBoundingClientRect().top + scrollY')
    group.locator('label').nth(0).click()
    group.locator('label').nth(1).click()
    expect(group.locator('[data-chosen]')).to_have_text('2 chosen')
    expect(form.get_by_text('Not sure yet')).to_be_hidden()
    after = send.evaluate('e => e.getBoundingClientRect().top + scrollY')
    assert abs(after - before) < 1, ('the form moved', before, after)
    group.locator('.invoiceninja-about__icon').first.click()
    expect(page.locator('dialog[open]')).to_be_visible()
    page.keyboard.press('Escape')
    page.goto(base + form_path + '?quote_product=P2')
    expect(page.locator('details[open] [data-chosen]')).to_have_text('1 chosen')

    browser.close()

assert not errors, errors
print('browser smoke ok')

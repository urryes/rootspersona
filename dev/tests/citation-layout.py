"""Check HTML exported with RP_CITATION_PREVIEW.
Usage: python citation-layout.py path/to/preview.html
Requires Playwright and Microsoft Edge.
"""
import sys
from pathlib import Path
from playwright.sync_api import sync_playwright
source=Path(sys.argv[1]).resolve()
with sync_playwright() as pw:
    browser=pw.chromium.launch(channel='msedge',headless=True)
    for width in (390,1280):
        page=browser.new_page(viewport={'width':width,'height':1000})
        page.goto(source.as_uri())
        page.locator('.rp-tpl').evaluate("e => e.insertAdjacentHTML('beforeend', '<ul class=\"rp-people\"><li>Family component</li></ul>')")
        # Add a long transcript to the real rendered citation, as in the user's example.
        box=page.locator('.rp-chron__facts .rp-event-sources').filter(has_text='First transcript')
        box.locator('li').first.evaluate("e => e.append(document.createTextNode((' Archival transcript, folio 17; documentary evidence.').repeat(45)))")
        before=box.bounding_box()['width']
        box.locator('summary').click()
        metrics=box.evaluate("e => ({width:e.getBoundingClientRect().width,container:e.closest('.rp-chron__facts').getBoundingClientRect().width})")
        assert abs(metrics['width']-metrics['container'])<2,metrics
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert page.locator('.rp-bio ul').first.evaluate("e=>getComputedStyle(e).listStyleType")=='disc'
        assert page.locator('.rp-bio ul ul').first.evaluate("e=>getComputedStyle(e).listStyleType")=='circle'
        assert page.locator('.rp-bio ol').first.evaluate("e=>getComputedStyle(e).listStyleType")=='decimal'
        assert page.locator('.rp-bio ul').first.evaluate("e=>parseFloat(getComputedStyle(e).paddingInlineStart)")>0
        assert page.locator('.rp-people').first.evaluate("e=>getComputedStyle(e).listStyleType")=='none'
        assert box.locator('li').count()==2
        box.locator('summary').focus();box.locator('summary').press('Enter')
        assert not box.locator('ol').is_visible()
        if width==1280: assert box.bounding_box()['width']<metrics['width']
        box.locator('summary').press('Enter')
        page.screenshot(path=str(source.with_name(f'citation-layout-{width}.png')),full_page=True)
        print(f'PASS {width}px: biography markers and indentation; genealogical lists unchanged; open sources {before:.0f} -> {metrics["width"]:.0f}px; keyboard and no overflow')
        page.close()
    browser.close()

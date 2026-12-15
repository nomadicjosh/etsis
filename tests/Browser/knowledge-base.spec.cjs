const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const fs = require("node:fs");
const path = require("node:path");
// Documentation fixtures must not contact a provider unless the dedicated live check is explicitly enabled.
test.beforeEach(async ({ page }) => {
  if (process.env.ETSIS_GISCUS_LIVE_TEST === "1") return;
  await page.route("**/*", route => new URL(route.request().url()).origin === "http://127.0.0.1:8127"
    ? route.continue() : route.abort());
});
const theme = fs.readFileSync(
  path.resolve("public/docs/assets/css/giscus.css"),
  "utf8",
);
const giscusConfig = JSON.parse(
  fs.readFileSync(
    path.resolve("public/docs/assets/giscus-config.json"),
    "utf8",
  ),
);
async function accessible(page) {
  const scan = await new AxeBuilder({ page })
    .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
    .analyze();
  expect(
    scan.violations.map((v) => ({
      id: v.id,
      targets: v.nodes.map((n) => n.target),
    })),
  ).toEqual([]);
  const reflow = await page.evaluate(() => ({
    width: innerWidth,
    document: document.documentElement.scrollWidth,
    outside: [...document.querySelectorAll("main *")]
      .filter((el) => el.getBoundingClientRect().right > innerWidth + 1)
      .slice(0, 8)
      .map((el) => ({
        tag: el.tagName,
        class: el.className,
        right: el.getBoundingClientRect().right,
      })),
  }));
  expect(reflow.document, JSON.stringify(reflow)).toBeLessThanOrEqual(
    reflow.width + 1,
  );
}
async function openFooterLink(page, name) {
  const footer = page.getByRole('navigation', { name: 'Footer navigation', exact: true });
  const link = footer.getByRole('link', { name, exact: true });
  if (!await link.isVisible()) {
    const fallback = footer.locator('.footer-fallback');
    if (await fallback.isVisible()) {
      if (await fallback.getAttribute('open') === null) await fallback.locator('summary').click();
    } else {
      const more = footer.getByRole('button', { name: 'More footer links', exact: true });
      if (await more.getAttribute('aria-expanded') !== 'true') await more.click();
    }
  }
  await link.click();
}
async function giscus(page, failFirst = false) {
  let scripts = 0;
  await page.route("https://giscus.app/client.js", (route) => {
    scripts++;
    if (failFirst && scripts === 1)
      return route.fulfill({ status: 503, body: "FICTIONAL PRIVATE ERROR" });
    return route.fulfill({
      contentType: "application/javascript",
      body: `
            window.__giscusAttributes=Object.fromEntries([...document.currentScript.attributes].map(a=>[a.name,a.value]));
            const frame=document.createElement('iframe');frame.src='https://giscus.app/fictional-preview/';frame.className='giscus-frame';frame.style.height='980px';
            document.currentScript.parentElement.append(frame);`,
    });
  });
  await page.route("https://giscus.app/fictional-preview/", (route) =>
    route.fulfill({
      contentType: "text/html",
      body: `<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Fictional theme preview</title><style>${theme}
        body{margin:0}main{display:grid;gap:20px;padding:8px}h2{margin:0;font-size:20px}.gsc-comment-header{display:flex;gap:12px;align-items:center}.avatar{width:38px;height:38px;border-radius:50%;background:#e0eee9;display:grid;place-items:center}.gsc-comment-box-tabs{display:flex;gap:10px}.gsc-comment-box-textarea{width:100%;box-sizing:border-box;border:0}button{padding:9px 15px;color:var(--color-btn-text);background:var(--color-btn-bg);border:1px solid var(--color-btn-border)}.primary{color:white;background:var(--color-btn-primary-bg)}.gsc-comment-box-buttons{display:flex;justify-content:flex-end}
        </style></head><body><main class="gsc-main"><h2>Fictional conversation preview</h2><section class="gsc-comment-box" aria-label="Write a comment"><div class="gsc-comment-box-tabs"><button type="button">Write</button><button type="button">Preview</button></div><label for="comment" style="display:block;padding:16px 16px 0">Your comment</label><textarea id="comment" class="gsc-comment-box-textarea" placeholder="Share a fictional example"></textarea><div class="gsc-comment-box-buttons"><button class="primary" type="button">Sign in with GitHub</button></div></section><article class="gsc-comment"><header class="gsc-comment-header"><span class="avatar" aria-hidden="true">JM</span><strong class="gsc-comment-author">Jordan · fictional example</strong></header><div class="gsc-comment-content markdown-body"><p>The command help explains the available options before we run a job.</p><pre><code><span class="pl-c"># Read command help first</span>\n<span class="pl-en">php codex</span> <span class="pl-s">help</span> sis:maintenance\n<span class="pl-k">--retry-after</span>=<span class="pl-c1">300</span></code></pre><blockquote>Use fictional examples in public discussions.</blockquote><button class="gsc-social-reaction-summary-item" type="button" aria-label="One fictional helpful reaction">Helpful · 1</button></div><div class="gsc-replies">Reply as part of the public discussion.</div></article></main></body></html>`,
    }),
  );
  return () => scripts;
}
test("home previews four guides per topic and category pages keep their place", async ({
  page,
}) => {
  await page.goto("/docs/");
  const cards = page.locator(".topic-card");
  await expect(cards).toHaveCount(12);
  await page.screenshot({ path: "/tmp/etsis-kb-home.png" });
  for (const card of await cards.all())
    await expect(card.locator("li")).toHaveCount(4);
  await page
    .getByRole("link", { name: "Getting started & your account", exact: true })
    .click();
  await expect(page.locator(".guide-card")).toHaveCount(4);
  await expect(page.getByLabel("Breadcrumb")).toContainText("Home");
  await page.getByRole("link", { name: "Next", exact: true }).click();
  await expect(page.locator(".collection-count")).toContainText("5–8");
  const first = page.locator(".guide-card h2 a").first(),
    title = await first.textContent();
  await first.click();
  await expect(page.getByRole("heading", { level: 1 })).toHaveText(title);
  await expect(page.getByLabel("Breadcrumb").locator("li")).toHaveCount(4);
  await accessible(page);
});
test("AJAX search supports task terms, role filtering and inert untrusted text", async ({
  page,
}) => {
  await page.goto("/docs/search.html?q=payment%20plan");
  await expect(page.locator("#search-results h2 a").first()).toHaveText(
    "Request and review a payment plan",
  );
  await page.getByRole("searchbox").fill("transcripts");
  await expect(page.locator("#search-results h2 a").first()).toHaveText(
    "Request, prepare and deliver a transcript",
  );
  await page.getByRole("searchbox").fill("how can I join the waitlist");
  await expect(page.locator("#search-results h2 a").first()).toHaveText(
    "Join and manage a section waitlist",
  );
  await page.getByLabel("Guides for", { exact: true }).selectOption("Students");
  await expect(page.locator("#search-status")).toContainText("Students");
  await page.getByRole("searchbox").fill("<img src=x onerror=alert(1)>");
  await expect(page.locator(".empty-results")).toBeVisible();
  await expect(page.locator("#search-results img")).toHaveCount(0);
  await page.getByRole("searchbox").fill("");
  await expect(page.locator(".guide-card").first()).toBeVisible();
  await accessible(page);
  expect(
    await page.evaluate(() => localStorage.length + sessionStorage.length),
  ).toBe(0);
});
test("definition questions find the glossary and preserve the original query", async ({ page }) => {
  const cases = [
    ['What does a course number mean?', 'Understand common etSIS terms'],
    ['What is a pursuit?', 'Understand common etSIS terms'],
    ['Please explain CEUs', 'Understand common etSIS terms'],
    ['What’s a catalog cohort?', 'Understand common etSIS terms'],
    ['Meaning of SAI', 'Understand common etSIS terms'],
    ['How does the waitlist work?', 'Join and manage a section waitlist'],
  ];
  for (const [query, title] of cases) {
    await page.goto('/docs/search.html?q=' + encodeURIComponent(query));
    await expect(page.getByRole('searchbox')).toHaveValue(query);
    await expect(page.locator('#search-results h2 a').first()).toHaveText(title);
    await expect(page.locator('#search-status')).toContainText(query);
    expect(new URL(page.url()).searchParams.get('q')).toBe(query);
  }
  await page.getByRole('searchbox').fill('What does fictional-nonexistent-zxq mean?');
  await expect(page.locator('.empty-results')).toBeVisible();
  await page.setViewportSize({ width: 320, height: 900 });
  await accessible(page);
});

test("question matching keeps meaningful words and the selected audience", async ({ page }) => {
  const fixture = [
    { id: 'fictional-mean-score', title: 'Mean score basics', summary: 'A fictional glossary entry.', text: 'Mean score', categoryTitle: 'Fictional examples', keywords: '', audience: ['Students'], minutes: 1 },
    { id: 'fictional-score', title: 'Score setup', summary: 'A fictional score-only entry.', text: 'Score', categoryTitle: 'Fictional examples', keywords: '', audience: ['Staff'], minutes: 1 },
  ];
  await page.route('**/docs/assets/search-index.json', route => route.fulfill({ json: fixture }));
  for (const query of ['mean score', 'What does mean score mean?']) {
    await page.goto('/docs/search.html?q=' + encodeURIComponent(query) + '&audience=Students');
    await expect(page.locator('.guide-card')).toHaveCount(1);
    await expect(page.locator('#search-results h2 a')).toHaveText('Mean score basics');
    await expect(page.getByLabel('Guides for', { exact: true })).toHaveValue('Students');
  }
  await page.getByLabel('Guides for', { exact: true }).selectOption('Staff');
  await expect(page.locator('.empty-results')).toBeVisible();
});

test("an unavailable index has a working retry and never invents results", async ({
  page,
}) => {
  let count = 0;
  await page.route("**/docs/assets/search-index.json", (route) =>
    ++count === 1
      ? route.fulfill({ status: 503, body: "Fictional failure" })
      : route.continue(),
  );
  await page.goto("/docs/search.html?q=waitlist");
  await page.getByRole("button", { name: "Try again", exact: true }).click();
  await expect(page.locator("#search-results h2 a").first()).toHaveText(
    "Join and manage a section waitlist",
  );
});
test("screenshot enlargement returns focus and copied console text is exact", async ({
  page,
}) => {
  await page.goto("/docs/articles/find-your-way/");
  const link = page.locator("[data-screenshot]");
  await link.focus();
  await page.keyboard.press("Enter");
  await expect(page.getByRole("dialog")).toBeVisible();
  await expect(page.getByRole("dialog")).toBeFocused();
  await page.keyboard.press("Escape");
  await expect(link).toBeFocused();
  await page.screenshot({ path: "/tmp/etsis-kb-article.png" });
  await page.goto(
    "/docs/articles/maintenance-mode/?private=fictional#section-2",
  );
  await page.evaluate(() =>
    Object.defineProperty(navigator, "clipboard", {
      value: {
        writeText: async (value) => {
          window.__copied = value;
        },
      },
    }),
  );
  const commandPanel = page
    .locator("details.kb-callout-developer")
    .filter({ hasText: "php codex sis:maintenance status" });
  await commandPanel.locator("summary").click();
  await commandPanel
    .getByRole("button", { name: "Copy command", exact: true })
    .click();
  expect(await page.evaluate(() => window.__copied)).toBe(
    "php codex sis:maintenance status\nphp codex sis:maintenance down --retry-after=300\nphp codex sis:maintenance up",
  );
  await page.getByRole("button", { name: "Copy link", exact: true }).click();
  expect(await page.evaluate(() => window.__copied)).toBe(
    "http://127.0.0.1:8127/docs/articles/maintenance-mode/",
  );
});
test("giscus loads only on request into the exact Support category with a styled isolated thread", async ({
  page,
}) => {
  const scripts = await giscus(page);
  await page.goto("/docs/articles/console-commands/?example=fictional");
  expect(scripts()).toBe(0);
  await page
    .getByRole("button", { name: "Load comments", exact: true })
    .click();
  const frame = page.frameLocator("iframe.giscus-frame");
  await expect(
    frame.getByRole("heading", { name: "Fictional conversation preview" }),
  ).toBeVisible();
  const attrs = await page.evaluate(() => window.__giscusAttributes);
  expect(attrs["data-repo"]).toBe("nomadicjosh/etsis");
  expect(attrs["data-category"]).toBe("Support");
  expect(attrs["data-category-id"]).toBe("DIC_kwDOAmLrg84DMRZQ");
  expect(attrs["data-term"]).toBe("etsis-kb/console-commands");
  expect(attrs["data-strict"]).toBe("1");
  expect(attrs["data-theme"]).toBe(giscusConfig.themeUrl || "light");
  expect(
    await page.locator('meta[name="giscus:backlink"]').getAttribute("content"),
  ).not.toContain("?");
  expect(
    await frame
      .locator(".gsc-comment")
      .evaluate((el) => getComputedStyle(el).borderRadius),
  ).toBe("16px");
  expect(
    await frame
      .locator("pre")
      .evaluate((el) => getComputedStyle(el).backgroundColor),
  ).toBe("rgb(241, 246, 248)");
  expect(
    await frame.locator(".pl-k").evaluate((el) => getComputedStyle(el).color),
  ).toBe("rgb(165, 61, 89)");
  await frame
    .locator("main")
    .screenshot({ path: "/tmp/etsis-kb-giscus-theme.png" });
  await page.setViewportSize({ width: 320, height: 900 });
  await accessible(page);
  expect(scripts()).toBe(1);
});
test("comment script failure offers a safe retry without duplicate frames", async ({
  page,
}) => {
  const scripts = await giscus(page, true);
  await page.goto("/docs/articles/console-commands/");
  await page
    .getByRole("button", { name: "Load comments", exact: true })
    .click();
  await expect(page.locator(".discussion-status")).toContainText(
    "could not load",
  );
  await expect(page.locator("body")).not.toContainText(
    "FICTIONAL PRIVATE ERROR",
  );
  await page
    .getByRole("button", { name: "Try comments again", exact: true })
    .click();
  await expect(page.locator("iframe.giscus-frame")).toHaveCount(1);
  expect(scripts()).toBe(2);
});
test("home, category, guide and search reflow at 320 pixels and enlarged text", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 900 });
  for (const url of [
    "/docs/",
    "/docs/categories/admissions/",
    "/docs/articles/console-commands/",
    "/docs/search.html?q=transcript",
  ]) {
    await page.goto(url);
    if (url.includes("search"))
      await expect(page.locator(".guide-card").first()).toBeVisible();
    await accessible(page);
    await page.addStyleTag({ content: "html{font-size:200% !important}" });
    await accessible(page);
  }
  await page.goto("/docs/");
  await page
    .getByRole("button", { name: "Open navigation", exact: true })
    .click();
  await expect(
    page.getByRole("link", { name: "Student guides", exact: true }),
  ).toBeVisible();
  await accessible(page);
  await page.screenshot({ path: "/tmp/etsis-kb-phone.png", fullPage: true });
});

test("categories has its own landing page and connects every collection", async ({
  page,
}) => {
  const response = await page.goto("/docs/categories/");
  expect(response.status()).toBe(200);
  const cards = page.locator(".category-index-card");
  await expect(cards).toHaveCount(12);
  await expect(
    cards.filter({ hasText: "Courses, programs & terms" }),
  ).toContainText("articles");
  await page
    .getByRole("link", { name: "Courses, programs & terms", exact: true })
    .click();
  await expect(page.locator(".guide-card")).toHaveCount(4);
  await page
    .getByLabel("Breadcrumb")
    .getByRole("link", { name: "Categories", exact: true })
    .click();
  await expect(page).toHaveURL(/\/docs\/categories\/$/);
  await page.setViewportSize({ width: 320, height: 900 });
  await accessible(page);
});

test("new reference topics expose permissions, examples and accessible tables", async ({
  page,
}) => {
  for (const id of [
    "grade-definitions",
    "term-types",
    "academic-departments",
  ]) {
    await page.goto(`/docs/articles/${id}/`);
    await expect(
      page.getByRole("note", { name: "Permissions needed", exact: true }),
    ).toContainText("sis:catalog:manage");
    await expect(page.locator(".kb-table").first()).toBeVisible();
    expect(
      (await page.locator(".article-body").textContent()).length,
    ).toBeGreaterThan(2400);
  }
  await page.goto("/docs/articles/grade-definitions/");
  await page.setViewportSize({ width: 320, height: 900 });
  const table = page.locator(".kb-table-scroll").first();
  await table.focus();
  await expect(table).toBeFocused();
  await accessible(page);
  await page.addStyleTag({ content: "html{font-size:200% !important}" });
  await accessible(page);
  await page.screenshot({ path: "/tmp/etsis-kb-expand-grade-phone.png" });
});

test("wide tables explain hidden columns and support keyboard scrolling after resizing", async ({ page }) => {
  await page.goto("/docs/articles/grade-definitions/");
  const table = page.locator(".kb-table-scroll").first();
  const help = page.locator(`#${await table.getAttribute("data-table-help")}`);
  await expect(help).toBeHidden();
  await expect(table).not.toHaveAttribute("tabindex");

  await page.setViewportSize({ width: 320, height: 900 });
  await expect(help).toBeVisible();
  await expect(table).toHaveAttribute("tabindex", "0");
  await expect(table).toHaveAccessibleDescription(/scroll sideways.*Left and Right Arrow keys/);
  const points = page.getByRole("cell", { name: "4.000", exact: true }).first();
  expect(await points.evaluate((element) => {
    const range = document.createRange();
    range.selectNodeContents(element);
    return range.getClientRects().length;
  })).toBe(1);
  const grade = page.getByRole("columnheader", { name: "Grade", exact: true }).first();
  expect(await grade.evaluate((element) => {
    const range = document.createRange();
    range.selectNodeContents(element);
    return range.getClientRects().length;
  })).toBe(1);
  await help.scrollIntoViewIfNeeded();
  await page.screenshot({ path: "/tmp/etsis-kb-reading-table-phone.png" });
  await table.focus();
  await page.keyboard.press("ArrowRight");
  await expect.poll(() => table.evaluate((element) => element.scrollLeft)).toBeGreaterThan(0);
  await expect(table).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(table).not.toBeFocused();
  await accessible(page);

  await page.setViewportSize({ width: 1440, height: 1000 });
  await expect(help).toBeHidden();
  const enlarged = await page.addStyleTag({ content: "html{font-size:200% !important}" });
  await expect(help).toBeVisible();
  await expect(table).toHaveAttribute("tabindex", "0");
  await accessible(page);
  await enlarged.evaluate((element) => element.remove());
  await expect(help).toBeHidden();
  await expect(table).not.toHaveAttribute("tabindex");
});

test("wide tables retain reading instructions and native scrolling without JavaScript", async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 320, height: 900 } });
  try {
    const page = await context.newPage();
    await page.goto("http://127.0.0.1:8127/docs/articles/grade-definitions/");
    const table = page.locator(".kb-table-scroll").first();
    await expect(table).toHaveAccessibleDescription(/scroll sideways.*Left and Right Arrow keys/);
    await expect(page.locator(".kb-table-help").first()).toBeVisible();
    await table.focus();
    await page.keyboard.press("ArrowRight");
    await expect.poll(() => table.evaluate((element) => element.scrollLeft)).toBeGreaterThan(0);
    await page.keyboard.press("Tab");
    await expect(table).not.toBeFocused();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(321);
  } finally {
    await context.close();
  }
});

test("technical disclosures work with the keyboard and their full text is searchable", async ({
  page,
}) => {
  await page.goto("/docs/articles/how-records-change/");
  const detail = page.locator("details.kb-callout-developer").first();
  await expect(detail).not.toHaveAttribute("open");
  await detail.locator("summary").focus();
  await page.keyboard.press("Enter");
  await expect(detail).toHaveAttribute("open", "");
  await expect(detail.locator(".callout-body")).toContainText(
    "sis_history_events",
  );
  await accessible(page);
  await page.goto("/docs/search.html?q=sis_history_events&audience=Developers");
  await expect(page.locator("#search-results")).toContainText(
    "What happens when you save, confirm, publish or correct a record?",
  );
  await page.goto("/docs/articles/operations-console/");
  await expect(
    page.getByRole("note", { name: "Super administrator", exact: true }),
  ).toContainText("protected super");
});

test("application guides use distinct task illustrations and retain fictional captions", async ({
  page,
}) => {
  const images = [];
  for (const id of [
    "start-application",
    "review-application",
    "application-follow-up",
    "admissions-follow-up-queue",
    "application-correction-request",
    "admission-decisions-offers",
  ]) {
    await page.goto(`/docs/articles/${id}/`);
    const image = page.locator(".guide-figure img");
    await expect(image).toHaveAttribute("alt", /fictional/i);
    images.push(await image.getAttribute("src"));
    await expect(page.locator(".guide-figure figcaption")).not.toBeEmpty();
  }
  expect(new Set(images).size).toBe(images.length);
  await page.goto("/docs/articles/website-submissions/");
  await page.screenshot({
    path: "/tmp/etsis-kb-expand-rich-article.png",
    fullPage: false,
  });
});

test("giscus stays light when the device requests a dark color scheme", async ({
  page,
}) => {
  await page.emulateMedia({ colorScheme: "dark" });
  await giscus(page);
  await page.goto("/docs/articles/console-commands/");
  await page
    .getByRole("button", { name: "Load comments", exact: true })
    .click();
  const frame = page.frameLocator("iframe.giscus-frame");
  await expect(
    frame.getByRole("heading", { name: "Fictional conversation preview" }),
  ).toBeVisible();
  expect(
    await frame
      .locator("body")
      .evaluate((el) => getComputedStyle(el).colorScheme),
  ).toBe("light");
  expect(
    await frame
      .locator("main")
      .evaluate((el) =>
        getComputedStyle(el).getPropertyValue("--color-canvas-default").trim(),
      ),
  ).toBe("#ffffff");
  expect(
    await frame
      .locator("pre")
      .evaluate((el) => getComputedStyle(el).backgroundColor),
  ).toBe("rgb(241, 246, 248)");
  await page.screenshot({
    path: "/tmp/etsis-kb-expand-light-comments.png",
    fullPage: false,
  });
});

test("a qualified absolute custom theme is passed to the provider", async ({
  page,
}) => {
  const themeUrl = "https://support.edutracsis.com/assets/css/giscus.css";
  await page.route("**/assets/giscus-config.json", (route) =>
    route.fulfill({ json: { ...giscusConfig, themeUrl } }),
  );
  await giscus(page);
  await page.goto("/docs/articles/console-commands/");
  await page
    .getByRole("button", { name: "Load comments", exact: true })
    .click();
  await expect
    .poll(() => page.evaluate(() => window.__giscusAttributes?.["data-theme"]))
    .toBe(themeUrl);
});

test("blank custom configuration uses light without requesting a local iframe theme", async ({
  page,
}) => {
  await page.route("**/assets/giscus-config.json", (route) =>
    route.fulfill({ json: { ...giscusConfig, themeUrl: "" } }),
  );
  let localThemeReads = 0;
  await page.route("**/assets/css/giscus.css", (route) => {
    localThemeReads++;
    return route.abort();
  });
  await page.emulateMedia({ colorScheme: "dark" });
  await giscus(page);
  await page.goto("/docs/articles/console-commands/");
  await page
    .getByRole("button", { name: "Load comments", exact: true })
    .click();
  await expect
    .poll(() => page.evaluate(() => window.__giscusAttributes?.["data-theme"]))
    .toBe("light");
  await expect(page.locator("iframe.giscus-frame")).toHaveCSS(
    "color-scheme",
    "light dark",
  );
  await expect(page.locator("iframe.giscus-frame")).toHaveCSS(
    "background-color",
    "rgb(255, 255, 255)",
  );
  expect(localThemeReads).toBe(0);
});

test("live giscus applies the selected light stylesheet and paints a white canvas", async ({
  page,
}) => {
  test.skip(
    process.env.ETSIS_GISCUS_LIVE_TEST !== "1",
    "Explicit anonymous public-provider verification only.",
  );
  await page.emulateMedia({ colorScheme: "dark" });
  await page.goto("/docs/articles/console-commands/");
  await page
    .getByRole("button", { name: "Load comments", exact: true })
    .click();
  const embed = page.locator("iframe.giscus-frame");
  const frame = page.frameLocator("iframe.giscus-frame");
  await expect(frame.locator("textarea")).toBeVisible({ timeout: 10000 });
  const selectedTheme = new URL(await embed.getAttribute("src")).searchParams.get(
    "theme",
  );
  expect(selectedTheme).toBe(giscusConfig.themeUrl || "light");
  await expect
    .poll(() =>
      frame
        .locator("main")
        .evaluate((el) =>
          getComputedStyle(el)
            .getPropertyValue("--color-canvas-default")
            .trim(),
        ),
    )
    .toMatch(/^#(?:fff|ffffff)$/i);
  if (giscusConfig.themeUrl) {
    await expect
      .poll(() =>
        frame
          .locator("main")
          .evaluate((el) =>
            getComputedStyle(el).getPropertyValue("--color-accent-fg").trim(),
          ),
      )
      .toBe("#087668");
  }
  const screenshot = await embed.screenshot({
    path: "/tmp/etsis-giscus-live-theme.png",
  });
  const pixel = require("node:child_process")
    .execFileSync(
      "magick",
      ["-limit", "thread", "1", "png:-", "-format", "%[pixel:p{2,2}]", "info:"],
      { input: screenshot, timeout: 4000 },
    )
    .toString();
  expect(pixel).toMatch(/(?:srgb|srgba)\(255,255,255(?:,1)?\)/);
  await accessible(page);
});

// Audit every static page, including normally collapsed technical guidance, in small serial batches.
function staticPages(directory, prefix = '/docs/') {
  return fs.readdirSync(directory, { withFileTypes: true }).flatMap(entry => {
    const filename = path.join(directory, entry.name);
    if (entry.isDirectory()) return staticPages(filename, prefix + entry.name + '/');
    return entry.name.endsWith('.html') ? [prefix + (entry.name === 'index.html' ? '' : entry.name)] : [];
  }).sort();
}
const pagesToAudit = staticPages(path.resolve('public/docs'));
const accessibilityBatchSize = 5;
for (let start = 0; start < pagesToAudit.length; start += accessibilityBatchSize) {
  const pages = pagesToAudit.slice(start, start + accessibilityBatchSize);
  test(`site accessibility batch ${String(start / accessibilityBatchSize + 1).padStart(2, '0')}`, async ({ page }) => {
    if (process.env.ETSIS_KB_A11Y_NARROW === '1') await page.setViewportSize({ width: 320, height: 900 });
    for (const url of pages) {
      await page.goto(url);
      await page.locator('main').waitFor();
      if (process.env.ETSIS_KB_A11Y_TEXT_SCALE === '200') {
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%'));
      }
      await page.evaluate(() => document.querySelectorAll('details').forEach(details => { details.open = true; }));
      const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
      expect(result.violations.map(v => ({ page: url, id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
      expect(await page.locator('main').getAttribute('tabindex'), url).toBe('-1');
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), url).toBe(true);
    }
  });
}

test('reading navigation preserves keyboard focus and does not capture character shortcuts', async ({ page }) => {
  await page.goto('/docs/');
  await page.keyboard.press('Tab');
  await expect(page.getByRole('link', { name: 'Skip to content', exact: true })).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(page.locator('main')).toBeFocused();
  await page.keyboard.press('/');
  await expect(page.locator('#site-search')).not.toBeFocused();
  await page.setViewportSize({ width: 320, height: 900 });
  await page.getByRole('button', { name: 'Open navigation', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Close navigation', exact: true })).toHaveAttribute('aria-expanded', 'true');
  await page.getByRole('navigation', { name: 'Main navigation', exact: true }).getByRole('link', { name: 'Browse topics', exact: true }).click();
  await expect(page.locator('h1')).toHaveText('Find your corner of etSIS.');
  await page.goto('/docs/articles/term-types/');
  await page.locator('.article-outline-mobile > summary').click();
  await page.getByRole('navigation', { name: 'On this page', exact: true }).locator('a[href="#section-2"]').focus();
  await page.keyboard.press('Enter');
  await expect(page.locator('#section-2')).toBeFocused();
  await page.addStyleTag({ content: '* {line-height:1.5 !important; letter-spacing:0.12em !important; word-spacing:0.16em !important} p {margin-bottom:2em !important}' });
  await accessible(page);
  await page.screenshot({ path: '/tmp/etsis-kb-edit-reading-mobile.png' });
  await page.emulateMedia({ forcedColors: 'active' });
  await expect(page.locator('#section-2')).toBeFocused();
  expect(await page.locator('#section-2').evaluate(el => getComputedStyle(el).outlineStyle)).not.toBe('none');
});

test('article boundary links and search pagination keep keyboard focus visible', async ({ page }) => {
  await page.goto('/docs/articles/grade-definitions/');
  const contents = page.locator('.article-toc');
  await contents.locator('a[href="#article-permissions"]').focus();
  await page.keyboard.press('Enter');
  await expect(page.locator('#article-permissions')).toBeFocused();
  await expect(page.locator('#article-permissions')).toBeInViewport();
  expect(await page.locator('#article-permissions').evaluate(el => getComputedStyle(el).outlineStyle)).not.toBe('none');
  await contents.locator('a[href="#discussion-title"]').focus();
  await page.keyboard.press('Enter');
  await expect(page.locator('#discussion-title')).toBeFocused();
  await expect(page.locator('#discussion-title')).toBeInViewport();
  expect(await page.locator('#discussion-title').evaluate(el => getComputedStyle(el).outlineStyle)).not.toBe('none');

  await page.goto('/docs/search.html');
  await page.getByRole('button', { name: 'Next', exact: true }).focus();
  await page.keyboard.press('Enter');
  const status = page.locator('#search-status');
  await expect(status).toBeFocused();
  await expect(status).toBeInViewport();
  await expect(status).toContainText('Showing 9–16');
  expect(await status.evaluate(el => getComputedStyle(el).outlineStyle)).not.toBe('none');
  await page.screenshot({ path: '/tmp/etsis-kb-final-review-focus-search.png' });
  await page.keyboard.press('Tab');
  await expect(page.locator('.guide-card h2 a').first()).toBeFocused();
  await accessible(page);
});

test('collection navigation stays below the contents list while the article scrolls', async ({ page }) => {
  await page.goto('/docs/articles/common-terms/');
  const aside = page.locator('.article-toc');
  const contents = aside.locator('nav');
  const collection = aside.locator('.toc-category');
  const top = await collection.evaluate(el => el.getBoundingClientRect().top + scrollY);
  await page.evaluate(y => scrollTo(0, y - 200), top);
  await expect(collection).toBeInViewport();
  const navigationBox = await contents.boundingBox();
  const collectionBox = await collection.boundingBox();
  expect(navigationBox.y + navigationBox.height).toBeLessThanOrEqual(collectionBox.y);
  await page.setViewportSize({ width: 1200, height: 650 });
  await contents.locator('a[href="#discussion-title"]').focus();
  await expect(collection).toBeInViewport();
  await expect(contents.locator('a[href="#discussion-title"]')).toBeInViewport();
  const lastLink = await contents.locator('a[href="#discussion-title"]').boundingBox();
  const pinnedCollection = await collection.boundingBox();
  expect(lastLink.y + lastLink.height).toBeLessThanOrEqual(pinnedCollection.y);
  await page.screenshot({ path: '/tmp/etsis-kb-finding-sidebar-desktop.png' });
  await accessible(page);
  await page.setViewportSize({ width: 1200, height: 400 });
  await collection.scrollIntoViewIfNeeded();
  await expect(collection).toBeInViewport();
  const shortNavigation = await contents.boundingBox();
  const shortCollection = await collection.boundingBox();
  expect(shortNavigation.y + shortNavigation.height).toBeLessThanOrEqual(shortCollection.y);
  await page.setViewportSize({ width: 320, height: 900 });
  await expect(aside).toBeHidden();
});

test('footer links stay in one centered row with a keyboard-accessible overflow menu', async ({ page }) => {
  await page.goto('/docs/articles/common-terms/');
  const footer = page.getByRole('navigation', { name: 'Footer navigation', exact: true });
  const row = footer.locator('.footer-link-row');
  await expect(row.locator(':scope > a')).toHaveCount(5);
  await footer.scrollIntoViewIfNeeded();
  const rowLinks = await row.locator(':scope > a').evaluateAll(links => links.map(link => {
    const box = link.getBoundingClientRect();
    return { left: box.left, right: box.right, top: box.top };
  }));
  expect(Math.max(...rowLinks.map(link => link.top)) - Math.min(...rowLinks.map(link => link.top))).toBeLessThan(2);
  const box = await row.boundingBox();
  expect(Math.abs((rowLinks[0].left + rowLinks.at(-1).right) / 2 - (box.x + box.width / 2))).toBeLessThan(2);
  await page.setViewportSize({ width: 320, height: 900 });
  await footer.scrollIntoViewIfNeeded();
  const more = footer.getByRole('button', { name: 'More footer links', exact: true });
  await expect(more).toBeVisible();
  await more.focus();
  await page.keyboard.press('ArrowDown');
  await expect(more).toHaveAttribute('aria-expanded', 'true');
  const menu = footer.locator('.footer-overflow-menu');
  await expect(menu).toBeVisible();
  const menuBox = await menu.boundingBox();
  expect(menuBox.x).toBeGreaterThanOrEqual(0);
  expect(menuBox.x + menuBox.width).toBeLessThanOrEqual(320);
  expect(menuBox.y).toBeGreaterThanOrEqual(0);
  expect(menuBox.y + menuBox.height).toBeLessThanOrEqual(900);
  await accessible(page);
  await page.screenshot({ path: '/tmp/etsis-kb-finding-footer-phone.png' });
  await page.keyboard.press('Escape');
  await expect(more).toBeFocused();
  await page.addStyleTag({ content: 'html{font-size:200% !important}' });
  await expect(more).toBeVisible();
  await more.click();
  await expect(menu).toBeVisible();
  await accessible(page);
  await page.keyboard.press('Escape');
  await more.focus();
  await page.setViewportSize({ width: 1440, height: 1000 });
  await expect(footer.locator('.footer-overflow')).toBeHidden();
  await expect(footer.locator(':focus')).toBeVisible();
});

test('article contents identifies permission, section and discussion locations', async ({ page }) => {
  await page.goto('/docs/articles/common-terms/');
  const desktop = page.locator('.article-toc');
  for (const hash of ['#article-permissions', '#section-1', '#discussion-title']) {
    const link = desktop.locator(`a[href="${hash}"]`);
    await link.focus();
    await page.keyboard.press('Enter');
    await expect(page.locator(hash)).toBeFocused();
    await expect(link).toHaveAttribute('aria-current', 'location');
    expect(await link.evaluate(el => getComputedStyle(el).textDecorationLine)).toContain('underline');
    await expect(desktop.locator('a[aria-current="location"]')).toHaveCount(1);
  }
  await page.setViewportSize({ width: 320, height: 900 });
  const mobile = page.locator('.article-outline-mobile');
  await mobile.locator('summary').click();
  const link = mobile.locator('a[href="#article-permissions"]');
  await link.focus();
  await page.keyboard.press('Enter');
  await expect(link).toHaveAttribute('aria-current', 'location');
  expect(await link.evaluate(el => getComputedStyle(el).textDecorationLine)).toContain('underline');
  await expect(mobile.locator('a[aria-current="location"]')).toHaveCount(1);
});

test('article references link to the right guide and section with readable labels', async ({ page }) => {
  await page.goto('/docs/articles/common-terms/');
  const glossary = page.getByRole('contentinfo').getByRole('link', { name: 'Glossary', exact: true });
  await expect(glossary).toHaveAttribute('href', '../../articles/common-terms/');
  const reference = page.locator('#section-7').getByRole('link', { name: 'Registered, attempted and earned credits:', exact: true });
  await expect(reference.locator('strong')).toHaveCount(1);
  await reference.focus();
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(/\/registered-credit-corrections\/#section-2$/);
  await expect(page.locator('#section-2')).toBeFocused();
  await expect(page.locator('#section-2 h2')).toHaveText('One course, several independent quantities');
  await page.goBack();
  await expect(page).toHaveURL(/\/common-terms\/$/);
  await page.setViewportSize({ width: 320, height: 900 });
  await page.locator('#section-9').scrollIntoViewIfNeeded();
  await accessible(page);
  await page.screenshot({ path: '/tmp/etsis-kb-guidance-glossary-phone.png' });
  await page.goto('/docs/search.html?q=glossary');
  await expect(page.locator('.guide-card').first()).toContainText('Understand common etSIS terms');
  expect(await page.locator('#search-results').textContent()).not.toContain('../');
});

test('inline guide references preserve code and refuse unsafe destinations', async () => {
  const { pathToFileURL } = require('node:url');
  const { inlineText, plainText } = await import(pathToFileURL(path.resolve('tools/knowledge-base/render.mjs')).href);
  expect(inlineText('[**Read the guide**](../common-terms/#section-7)')).toBe('<a href="../common-terms/#section-7"><strong>Read the guide</strong></a>');
  expect(plainText('[**Read the guide**](../common-terms/#section-7)')).toBe('Read the guide');
  expect(inlineText('`[literal](../common-terms/)`')).toBe('<code>[literal](../common-terms/)</code>');
  expect(inlineText('[unsafe](javascript:alert(1))')).not.toContain('<a');
  expect(inlineText('[escape](../../private/)')).not.toContain('<a');
  expect(inlineText('<img src=x onerror=alert(1)>')).not.toContain('<img');
});

test('topics and native technical disclosures remain usable without JavaScript', async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 320, height: 900 } });
  const page = await context.newPage();
  try {
    await page.goto('http://127.0.0.1:8127/docs/');
    await expect(page.getByRole('navigation', { name: 'Main navigation', exact: true }).getByRole('link', { name: 'Browse topics', exact: true })).toBeVisible();
    await page.getByRole('navigation', { name: 'Main navigation', exact: true }).getByRole('link', { name: 'Browse topics', exact: true }).click();
    await expect(page.locator('h1')).toHaveText('Find your corner of etSIS.');
    await page.goto('http://127.0.0.1:8127/docs/articles/maintenance-mode/');
    await expect(page.locator('[data-print]')).toBeHidden();
    await expect(page.locator('[data-copy-link]')).toBeHidden();
    await expect(page.locator('[data-copy-code]').first()).toBeHidden();
    await expect(page.locator('.guide-tools-fallback')).toContainText('browser’s Print command');
    await expect(page.locator('.guide-tools-fallback')).toBeVisible();
    await expect(page.locator('.discussion-launch')).toBeHidden();
    await expect(page.locator('.discussion-section noscript p')).toBeVisible();
    const details = page.locator('details.kb-callout-developer').first();
    await details.locator('summary').focus();
    await page.keyboard.press('Enter');
    await expect(details).toHaveAttribute('open', '');
    await expect(page.getByRole('link', { name: 'Open Support discussions on GitHub', exact: true })).toBeVisible();
    await page.locator('.article-outline-mobile > summary').focus();
    await page.keyboard.press('Enter');
    await page.locator('.article-outline-mobile a[href="#article-permissions"]').focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('#article-permissions')).toBeFocused();
    await expect(page.locator('#article-permissions')).toBeInViewport();
    await page.locator('.article-outline-mobile a[href="#discussion-title"]').focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('#discussion-title')).toBeFocused();
    await expect(page.locator('#discussion-title')).toBeInViewport();
    await page.screenshot({ path: '/tmp/etsis-kb-final-review-focus-phone.png' });
    await page.goto('http://127.0.0.1:8127/docs/search.html?q=transcript');
    await expect(page.locator('.kb-search')).toBeHidden();
    await expect(page.locator('.search-filters')).toBeHidden();
    await expect(page.locator('#search-status')).toBeHidden();
    await page.getByRole('link', { name: 'Browse all topics', exact: true }).click();
    await expect(page.locator('h1')).toHaveText('Find your corner of etSIS.');
    await openFooterLink(page, 'Accessibility');
    await expect(page.locator('.native-reading-help')).toBeVisible();
    const nativeFooter = page.getByRole('navigation', { name: 'Footer navigation', exact: true });
    await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
    await nativeFooter.locator('summary').focus();
    await page.keyboard.press('Enter');
    const nativeLinks = nativeFooter.locator('.footer-native-links');
    await expect(nativeLinks).toBeVisible();
    const nativeBox = await nativeLinks.boundingBox();
    expect(nativeBox.x).toBeGreaterThanOrEqual(0);
    expect(nativeBox.x + nativeBox.width).toBeLessThanOrEqual(320);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    await openFooterLink(page, 'Glossary');
    await page.locator('#section-7').getByRole('link', { name: 'Registered, attempted and earned credits:', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/registered-credit-corrections\/#section-2$/);
    await expect(page.locator('#section-2')).toBeFocused();
  } finally { await context.close(); }
});

test('developer audience URLs, copy announcements and print disclosures preserve their state', async ({ page }) => {
  await page.goto('/docs/search.html?audience=Developers');
  await expect(page.getByLabel('Guides for', { exact: true })).toHaveValue('Developers');
  await expect(page.locator('#search-status')).toContainText('Developers');
  await expect(page.locator('#search-status')).toContainText('Showing');
  await page.goto('/docs/articles/maintenance-mode/');
  const disclosures = page.locator('details');
  const count = await disclosures.count();
  await page.locator('details.kb-callout-developer').first().locator('summary').click();
  await page.evaluate(() => window.dispatchEvent(new Event('beforeprint')));
  await expect(page.locator('details[open]')).toHaveCount(count);
  await page.evaluate(() => window.dispatchEvent(new Event('beforeprint')));
  await page.evaluate(() => window.dispatchEvent(new Event('afterprint')));
  await expect(page.locator('details[open]')).toHaveCount(1);
  await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', { value: { writeText: async () => {} } }));
  await page.getByRole('button', { name: 'Copy link', exact: true }).click();
  await expect(page.locator('#kb-announcement')).toHaveText('Link copied.');
  await openFooterLink(page, 'Accessibility');
  await expect(page.locator('h1')).toHaveText('Accessibility and reading help');
  await accessible(page);
  await page.goto('/docs/articles/report-studio/');
  await page.locator('#section-1').scrollIntoViewIfNeeded();
  await page.screenshot({ path: '/tmp/etsis-kb-edit-reading-desktop.png' });
});

test('long configuration examples wrap at narrow widths without changing copied text', async ({ page }) => {
  await page.route('**/*', route => new URL(route.request().url()).origin === 'http://127.0.0.1:8127'
    ? route.continue() : route.abort());
  await page.setViewportSize({ width: 320, height: 900 });
  await page.goto('/docs/articles/operations-console/#section-8');
  const disclosure = page.locator('#section-8 details.kb-callout-developer').first();
  await disclosure.locator('summary').focus();
  await page.keyboard.press('Enter');
  await expect(disclosure).toHaveAttribute('open', '');
  const pre = disclosure.locator('pre');
  const source = await pre.locator('code').textContent();
  for (const size of ['100%', '200%']) {
    await page.evaluate(value => document.documentElement.style.setProperty('font-size', value), size);
    expect(await pre.evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    await expect(pre.locator('code')).toHaveText(source, { useInnerText: false });
    await accessible(page);
  }
  await pre.focus();
  await expect(pre).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(pre).not.toBeFocused();
  await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {
    configurable: true,
    value: { writeText: async value => { window.__kbCopiedConfiguration = value; } },
  }));
  await disclosure.getByRole('button', { name: 'Copy example', exact: true }).click();
  await expect.poll(() => page.evaluate(() => window.__kbCopiedConfiguration)).toBe(source);
});

test('private editorial sources and repository metadata are excluded from the public site', async ({ page }) => {
  for (const path of ['/docs/.git/HEAD', '/docs/.git/config', '/docs/.git/index', '/docs/%2egit/HEAD',
    '/docs/.env', '/docs/managed-hosting-architecture.md', '/docs/sis-hosting-conversation.md']) {
    const response = await page.request.get(path);
    expect(response.status(), path).toBe(404);
  }
  await page.goto('/docs/articles/independent-installations/');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Understand an institution’s SIS installation');
  await expect(page.locator('main')).not.toContainText('proposed hosting service');
  await expect(page.locator('main')).not.toContainText('control plane');
  const index = await page.request.get('/docs/assets/search-index.json');
  expect(index.status()).toBe(200);
  const search = await index.text();
  for (const privateText of ['managed-hosting-architecture.md', 'sis-hosting-conversation.md',
    'proposed hosting service', 'proposed provisioning lifecycle']) expect(search).not.toContain(privateText);
});

test("find and follow the missing Person recovery walkthrough with the keyboard", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 800 });
  await page.goto("/docs/search.html?q=missing_projection&audience=Developers");
  const result = page.locator('#search-results a[href*="history-verification-and-checkpoints"]');
  await expect(result.first()).toBeVisible();
  await result.first().press("Enter");
  const section = page.locator("main section").filter({
    has: page.getByRole("heading", { name: "Restore a missing canonical Person", exact: true }),
  }).last();
  const steps = section.locator("details.kb-callout-developer");
  await expect(steps).toHaveCount(4);
  for (let i = 0; i < 4; ++i) {
    const step = steps.nth(i);
    await expect(step.locator("summary")).toContainText("Step " + (i + 1));
    await step.locator("summary").press("Enter");
    await expect(step).toHaveAttribute("open", "");
  }
  const inspect = "php codex sis:projections:person-profile --person=PERSON_ULID --component=person --json";
  await expect(section.locator("pre code")).toHaveText([inspect, inspect + " --apply", inspect]);
  await expect(steps.first()).toContainText("missing_projection");
  await expect(steps.nth(2)).toContainText("maintenance_required");
  await expect(steps.last()).toContainText("Expect ready");
  expect(await section.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
  const selector = "#" + await section.getAttribute("id");
  expect((await new AxeBuilder({ page }).include(selector)
    .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"]).analyze()).violations.map(v => v.id)).toEqual([]);
});

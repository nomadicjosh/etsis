const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const fs = require("node:fs");
const path = require("node:path");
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
    fullPage: true,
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
    fullPage: true,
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
});

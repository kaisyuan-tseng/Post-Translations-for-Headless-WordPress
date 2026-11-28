/**
 * 浏览器冒烟：后台两个界面 + admin bar 链接。
 *
 * 覆盖 PHP 用例覆盖不到的部分：区块编辑器是否还能挂上面板、全页译文编辑页的
 * 媒体库弹窗是否还能打开（assets/admin.js 清理后必须仍然可用）、admin bar 的
 * 查看/预览链接是否带语言。
 *
 * 用法（需要 playwright）：
 *   PT_COOKIE=$(php tests/make-cookie.php) \
 *   PT_POST_ID=6250 PT_LANG=zh-hans \
 *   NODE_PATH=/path/to/node_modules node tests/browser-smoke.js
 *
 * 环境变量：
 *   PT_BASE_URL  站点地址，默认 http://localhost:8081
 *   PT_COOKIE    管理员 Cookie 串（两个 cookie，分号分隔）
 *   PT_POST_ID   已添加该语言译文的文章 ID
 *   PT_LANG      语言代码，默认 zh-hans
 */

const { chromium } = require("playwright");

const BASE = (process.env.PT_BASE_URL || "http://localhost:8081").replace(/\/+$/, "");
const COOKIE = process.env.PT_COOKIE || "";
const POST_ID = process.env.PT_POST_ID || "";
const LANG = process.env.PT_LANG || "zh-hans";

if (!COOKIE || !POST_ID) {
	console.error("缺少参数：PT_COOKIE / PT_POST_ID（见文件头注释）。");
	process.exit(1);
}

const failures = [];
const consoleErrors = [];

function check(name, ok, detail) {
	if (ok) {
		console.log("  ok    " + name);
		return;
	}
	failures.push(name + (detail ? " — " + detail : ""));
	console.log("  FAIL  " + name + (detail ? "\n        " + detail : ""));
}

function cookies(raw) {
	const host = new URL(BASE).hostname;

	return raw
		.split("; ")
		.map((pair) => {
			const at = pair.indexOf("=");
			return {
				name: pair.slice(0, at),
				value: pair.slice(at + 1),
				domain: host,
				path: "/",
				httpOnly: true,
				secure: false
			};
		});
}

(async () => {
	const browser = await chromium.launch({ headless: true });
	const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
	await context.addCookies(cookies(COOKIE));

	const page = await context.newPage();
	page.on("pageerror", (error) => consoleErrors.push("pageerror: " + error.message));
	page.on("console", (message) => {
		if (message.type() === "error") consoleErrors.push("console: " + message.text());
	});

	/* 1. 区块编辑器的译文模式 */
	await page.goto(
		`${BASE}/wp-admin/post.php?post=${POST_ID}&action=edit&posttrans_lang=${LANG}`,
		{ waitUntil: "domcontentloaded", timeout: 90000 }
	);
	await page.waitForSelector(
		".interface-interface-skeleton__sidebar, .edit-post-sidebar, .editor-sidebar",
		{ timeout: 60000 }
	);
	await page.waitForTimeout(2500);

	const bodyText = await page.evaluate(() => document.body.innerText);

	check("区块编辑器：侧边栏出现语言面板", /Language versions|语言版本/.test(bodyText));
	check("区块编辑器：面板不再出现「重新构建站点」", !/Rebuild the site|重新构建站点/.test(bodyText));
	check("区块编辑器：译文模式条可见", (await page.locator(".posttrans-mode").count()) > 0);

	const adminBarHref = await page.evaluate(() => {
		const link = document.querySelector("#wp-admin-bar-view a, #wp-admin-bar-preview a");
		return link ? link.getAttribute("href") || "" : "";
	});
	check("admin bar：查看/预览链接带语言参数", adminBarHref.indexOf("posttrans_lang=" + LANG) !== -1, adminBarHref);

	/* 2. 全页译文编辑页 */
	await page.goto(`${BASE}/wp-admin/admin.php?page=posttrans-editor&post=${POST_ID}&lang=${LANG}`, {
		waitUntil: "domcontentloaded",
		timeout: 60000
	});

	const actions = await page.locator("a.page-title-action").count();
	check("全页编辑页：标题旁有两个动作按钮（回原文 / 预览）", actions >= 2, "实际 " + actions);

	const previewHref = await page.evaluate(() => {
		const links = Array.from(document.querySelectorAll("a.page-title-action"));
		const hit = links.find((link) => (link.getAttribute("href") || "").indexOf("posttrans_lang=") !== -1);
		return hit ? hit.getAttribute("href") : "";
	});
	check("全页编辑页：预览按钮指向译文地址", previewHref.indexOf("posttrans_lang=" + LANG) !== -1, previewHref);

	const setLink = page.locator(".posttrans-featured__set").first();
	if (await setLink.count()) {
		await setLink.click();
		await page.waitForTimeout(1500);
		const modal = await page.locator(".media-modal").count();
		check("全页编辑页：封面「设置特色图像」能打开媒体库", modal > 0);
	} else {
		check("全页编辑页：有封面设置入口", false, "找不到 .posttrans-featured__set");
	}

	check("没有 JS 报错", consoleErrors.length === 0, consoleErrors.join(" | "));

	await browser.close();

	if (failures.length) {
		console.error("\nFAILED: " + failures.length);
		process.exit(1);
	}

	console.log("\nALL PASSED");
})();

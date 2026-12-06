module.exports = async (page, id, url = '/portal/student/applications/') => {
    const response = await page.request.get(url);
    const text = (await response.text()).match(new RegExp(`<script id="${id}" type="application/json">([\\s\\S]*?)</script>`))?.[1];
    if (!text) throw new Error('The admission labels were not rendered.');
    await page.evaluate(({ text, id }) => {
        const labels = document.createElement('script'); labels.id = id; labels.type = 'application/json';
        labels.textContent = text; document.body.append(labels);
    }, { text, id });
};

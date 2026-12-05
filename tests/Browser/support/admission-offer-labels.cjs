module.exports = async page => {
    const response = await page.request.get('/portal/student/applications/');
    const text = (await response.text()).match(/<script id="admission-offer-labels" type="application\/json">([\s\S]*?)<\/script>/)?.[1];
    if (!text) throw new Error('The offer labels were not rendered.');
    await page.evaluate(text => {
        const labels = document.createElement('script'); labels.id = 'admission-offer-labels'; labels.type = 'application/json';
        labels.textContent = text; document.body.append(labels);
    }, text);
};

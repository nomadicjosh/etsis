/* Staff and owner waitlist channels keep their existing authorization boundaries. */
window.createSectionWaitlist = function (ui) {
    'use strict';
    const configNode = document.getElementById('workspace-config') || document.getElementById('campus-config');
    const config = configNode ? JSON.parse(configNode.textContent) : {};
    const open = ui.open || ((title, studentId = null) =>
        ui.openDrawer(title, config.waitlist_staff_labels.eyebrow, { studentId }));
    const requests = window.createWaitlistRequests({ ...ui, open });
    let office = null;
    const staff = () => office ??= window.createStaffWaitlists({ ...ui, open, labels: config.waitlist_staff_labels });
    return { place: requests.place, mine: requests.mine, recover: requests.recover,
        policy: (...args) => staff().policy(...args), staff: (...args) => staff().staff(...args) };
};

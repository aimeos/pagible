/** @license MIT, https://opensource.org/license/mit */

// maximum number of agents the server deletes at once, see dropAgent in the GraphQL schema
export const DROP_BATCH = 100;

// number of runs loaded at once
export const RUNS_BATCH = 20;

// milliseconds between the list updates while agents are running
export const POLL_INTERVAL = 15000;

// default values of the agent form
export const blank = () => ({
  name: "",
  prompt: "",
  instructions: "",
  status: false,
  publish: false,
  schedule: "",
  events: [],
  parentId: "",
});

// form values of an agent returned by the server
export function toForm(item) {
  return {
    name: item.name,
    prompt: item.prompt,
    instructions: item.instructions ?? "",
    status: item.status,
    publish: item.publish,
    schedule: item.schedule ?? "",
    events: [...item.events],
    parentId: item.parent_id ?? "",
  };
}

// GraphQL input of the form values, empty optional values are removed on the server
// the page limits the content changes and is hidden without events, so it's removed then
export function toInput(form) {
  return {
    name: form.name.trim(),
    prompt: form.prompt.trim(),
    instructions: form.instructions.trim(),
    status: form.status,
    publish: form.publish,
    schedule: form.schedule.trim() || null,
    events: form.events,
    parent_id: (form.events.length && form.parentId.trim()) || null,
  };
}

// cron expressions with five fields like "0 6 * * 1", checked by the server in detail
export function validSchedule(value) {
  const schedule = (value ?? "").trim();
  return !schedule || /^(@(yearly|annually|monthly|weekly|daily|midnight|hourly)|(\S+\s+){4}\S+)$/i.test(schedule);
}

/**
 * Translated name of a run status
 *
 * @param {Function} $pgettext Translation function of the component
 * @param {String} status Status reported by the server
 * @returns {String} Translated text
 */
export function statusText($pgettext, status) {
  return {
    running: $pgettext("agents", "Running"),
    done: $pgettext("agents", "Done"),
    failed: $pgettext("agents", "Failed"),
  }[status] || status || "";
}

/**
 * Translated name of a run trigger
 *
 * @param {Function} $pgettext Translation function of the component
 * @param {String} trigger Trigger reported by the server
 * @returns {String} Translated text
 */
export function triggerText($pgettext, trigger) {
  return {
    schedule: $pgettext("agents", "Scheduled"),
    event: $pgettext("agents", "Content changes"),
    manual: $pgettext("agents", "Started manually"),
  }[trigger] || trigger || "";
}

// theme color of a run status
export function statusColor(status) {
  return { done: "success", failed: "error", running: "info" }[status];
}

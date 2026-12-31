// modules/release-job.js
// Starts a download/destroy job, polls its log and re-attaches to it when the page is
// opened again. Needs window.RELEASE_CONFIG (see release-api.js) and the elements:
// #btn-download / #btn-destroy (data-job-action), the Cancel input, #log-container, #job-status, #log-area,
// #partial-box (buttons with data-partial-action + data-release), and the form fields
// release_item, lib32, ports and src.

import { releaseCfg, postAction, fetchStatus, fetchPage } from "./release-api.js";
import { initLog, resetLog, appendLog } from "./release-log.js";
import { initNotifications } from "./notification.js";
import { savePending, hasPending, claimPending, notifyEnded } from "./release-notify.js";

const $ = (id) => document.getElementById(id);
const field = (name) => document.getElementsByName(name)[0];

let offset = 0;
let timer = null;
let polling = false;
// The finished job (release and state) whose log is on screen, null while one runs.
let shownJob = null;
// True once this page started a job or saw one running: refresh the lists when it ends.
let watching = false;
// Grows when the view is left, so that an answer still on its way is ignored.
let generation = 0;

export function initReleaseJob() {
  initLog($("log-area"));
  document.addEventListener("click", onClick);
  startPolling(); // re-attach to a running job, or show the last result
}

// The view was left without leaving the page (js/tabs.js): no listener nor polling stays.
export function destroyReleaseJob() {
  generation++;
  document.removeEventListener("click", onClick);
  stopPolling();
  offset = 0;
  polling = false;
  shownJob = null;
  watching = false;
}

// --- events -----------------------------------------------------------------------------

function onClick(event) {
  if (event.target.closest('input[name="Cancel"]')) {
    event.preventDefault(); // no form submit: no spinner, no full page reload
    cancelAndLeave();
    return;
  }
  const jobButton = event.target.closest("[data-job-action]");
  if (jobButton) {
    startJob(jobButton.dataset.jobAction, field("release_item").value);
    return;
  }
  const partialButton = event.target.closest("[data-partial-action]");
  if (partialButton) {
    const { partialAction, release } = partialButton.dataset;
    if (partialAction === "resume") {
      field("release_item").value = release;
      startJob("bootstrap", release);
    } else {
      discardPartial(release);
    }
  }
}

// --- actions ----------------------------------------------------------------------------

async function startJob(mode, release) {
  if (!release) {
    return;
  }
  if (mode === "destroy" && !confirm(releaseCfg.text.confirmDestroy)) {
    return;
  }
  // The click is the moment browsers allow asking for notification permission.
  initNotifications();
  setBusy(true);
  try {
    const result = await postAction({
      action: "start",
      mode,
      release,
      lib32: field("lib32").checked,
      ports: field("ports").checked,
      src: field("src").checked,
    });
    if (!result.ok) {
      alert(result.error);
      setBusy(false);
      return;
    }
    offset = 0;
    watching = true;
    shownJob = null;
    savePending(mode, release);
    resetLog();
    $("log-container").style.display = "block";
    startPolling();
  } catch (error) {
    alert(error);
    setBusy(false);
  }
}

// Cancel: stop the download in progress (if any), forget its staged files and go back to the
// containers list. A destroy keeps running; it is not safe to interrupt it.
async function cancelAndLeave() {
  try {
    await postAction({ action: "cancel" });
  } catch {
    // Leave anyway: the job, if it is still there, is shown when the user comes back.
  }
  claimPending();
  window.location.href = releaseCfg.containersPage;
}

// The result of a successful job has been shown: the server forgets it, so after F5 or
// changing view it is gone. What is on screen now stays until the page is left.
// Failed and interrupted jobs are kept: their log is what explains the problem.
async function dismissJob() {
  try {
    await postAction({ action: "dismiss" });
  } catch {
    // Not critical: the finished job is shown once more on the next visit.
  }
}

// The log on screen belongs to a download that was just discarded ("Interrupted. Press
// Download again to resume."): it would be misleading. Hide it and make the server forget the
// job so it does not come back after F5. A log of another release stays, it is still true.
function forgetShownJob() {
  shownJob = null;
  claimPending();
  $("log-container").style.display = "none";
  resetLog();
  setStatus("");
  dismissJob();
}

async function discardPartial(release) {
  if (!confirm(releaseCfg.text.confirmDiscard)) {
    return;
  }
  try {
    const result = await postAction({ action: "discard", release });
    if (!result.ok) {
      alert(result.error ?? "Error");
    } else if (shownJob?.release === release) {
      forgetShownJob();
    }
  } catch (error) {
    alert(error);
  }
  refreshLists();
}

// --- polling ----------------------------------------------------------------------------

function startPolling() {
  if (!timer) {
    timer = setInterval(poll, releaseCfg.pollMs);
  }
  poll();
}

function stopPolling() {
  clearInterval(timer);
  timer = null;
}

async function poll() {
  if (polling) {
    return;
  }
  polling = true;
  const current = generation;
  try {
    const status = await fetchStatus(offset);
    if (current !== generation) {
      return;
    }
    if (status.state === "none") {
      claimPending();
      stopPolling();
      setBusy(false);
      return;
    }
    $("log-container").style.display = "block";
    if (status.text) {
      offset = status.offset;
      appendLog(status.text);
    }
    showState(status);
  } catch {
    // Network hiccup: the job keeps running on the server, keep polling.
    if (current === generation) {
      setStatus(releaseCfg.text.connectionLost);
    }
  } finally {
    if (current === generation) {
      polling = false;
    }
  }
}

function showState({ state, mode, release }) {
  const isDownload = mode === "bootstrap";
  const text = releaseCfg.text;
  if (state === "running") {
    shownJob = null;
    watching = true;
    if (!hasPending()) {
      savePending(mode, release);
    }
    setBusy(true);
    setStatus(`${isDownload ? text.downloading : text.destroying} ${release} ...`);
    return;
  }

  stopPolling();
  setBusy(false);
  const messages = {
    done: text.completed,
    failed: isDownload ? text.failedDownload : text.failedDestroy,
    interrupted: isDownload ? text.interruptedDownload : text.interruptedDestroy,
  };
  const finished = `${release}: ${messages[state]}`;
  setStatus(finished);
  shownJob = { release, state };
  // Notify when the user is not looking at the result: the tab is hidden, or the job ended
  // while they were away (this page never saw it run, "watching" is false). A job they
  // watched finish in a visible tab needs no notification.
  if (claimPending() && (document.hidden || !watching)) {
    notifyEnded(mode, state, release);
  }
  if (state === "done") {
    dismissJob();
  }
  if (watching) {
    watching = false;
    refreshLists();
  }
}

// Refresh the "Installed Base" list and the partial downloads from the server without
// reloading the page (a reload would flicker the log).
async function refreshLists() {
  try {
    const doc = await fetchPage();
    // Inside the Containers page other tables and tokens come first: look in this view only.
    const view = $("log-container")?.closest("form");
    if (!view) {
      return;
    }
    const swap = (selector, property) => {
      const fresh = doc.querySelector(selector);
      const current = view.querySelector(selector);
      if (fresh && current) {
        current[property] = fresh[property];
      }
    };
    swap("table.area_data_settings thead", "innerHTML");
    swap("#partial-box", "innerHTML");
    swap('input[name="authtoken"]', "value");
  } catch {
    // The lists refresh on the next page load.
  }
}

// --- UI state ---------------------------------------------------------------------------

function setBusy(busy) {
  $("btn-download").disabled = $("btn-destroy").disabled = busy;
  document.querySelectorAll(".partial-btn").forEach((button) => {
    button.disabled = busy;
  });
}

function setStatus(text) {
  const element = $("job-status");
  if (element.textContent !== text) {
    element.textContent = text;
  }
}

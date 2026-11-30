import React from 'react';
import { createRoot } from 'react-dom/client';
import VideoPicker from './VideoPicker.jsx';
import './lesson-video.css';

async function mountPicker(host) {
  const config = window.simpleLMSLessonVideo;
  if (!host || !config || host.shadowRoot) return;

  let css = '';
  if (config.cssUrl) {
    const response = await fetch(config.cssUrl, { credentials: 'same-origin' });
    if (response.ok) css = await response.text();
  }
  const shadow = host.attachShadow({ mode: 'open' });
  const style = document.createElement('style');
  style.textContent = css;
  const mount = document.createElement('div');
  mount.className = 'simple-lms-lesson-video-picker';
  shadow.append(style, mount);
  createRoot(mount).render(<VideoPicker config={config} />);
}

function ensureMounted() {
  mountPicker(document.getElementById('slms-lesson-video-picker')).catch((error) => {
    console.error('[SimpleLMS]', error);
  });
}

ensureMounted();

// The block editor can re-render meta boxes; remount if the host is replaced.
const observer = new MutationObserver(() => ensureMounted());
observer.observe(document.body, { childList: true, subtree: true });
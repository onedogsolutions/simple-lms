import React from 'react';
import { createRoot } from 'react-dom/client';
import App from './App.jsx';
import './admin.css';

class AdminErrorBoundary extends React.Component {
  constructor(props) {
    super(props);
    this.state = { error: null };
  }

  static getDerivedStateFromError(error) {
    return { error };
  }

  componentDidCatch(error, info) {
    console.error('[SimpleLMS]', error, info);
  }

  render() {
    if (this.state.error) {
      return (
        <div style={{ margin: '16px 0', padding: '14px 16px', border: '1px solid #b32d2e', borderLeftWidth: '4px', borderRadius: '8px', background: '#fcf0f1', color: '#8a1f20', fontSize: '14px', lineHeight: 1.5 }}>
          <strong style={{ display: 'block', marginBottom: '4px' }}>The SimpleLMS workspace failed to render.</strong>
          <span>{String(this.state.error?.message || this.state.error)}</span>
          <div style={{ marginTop: '10px' }}>
            <button
              type="button"
              onClick={() => this.setState({ error: null })}
              style={{ cursor: 'pointer', font: 'inherit', padding: '6px 12px', borderRadius: '6px', border: '1px solid #b32d2e', background: '#fff', color: '#8a1f20' }}
            >
              Try again
            </button>
          </div>
        </div>
      );
    }
    return this.props.children;
  }
}

function renderApp(mount) {
  createRoot(mount).render(
    <AdminErrorBoundary>
      <App />
    </AdminErrorBoundary>
  );
}

function showFatalError(message) {
  const host = document.getElementById('simple-lms-admin-root');
  if (!host) return;
  host.textContent = '';
  const banner = document.createElement('div');
  banner.setAttribute('role', 'alert');
  banner.style.cssText = 'margin:16px 0;padding:14px 16px;border:1px solid #b32d2e;border-left:4px solid #b32d2e;border-radius:8px;background:#fcf0f1;color:#8a1f20;font-size:14px;line-height:1.5';
  const title = document.createElement('strong');
  title.textContent = 'The SimpleLMS workspace failed to start.';
  const detail = document.createElement('div');
  detail.textContent = message;
  banner.append(title, detail);
  host.append(banner);
}

async function mountAdmin() {
  const host = document.getElementById('simple-lms-admin-root');
  if (!host) return;

  const config = window.simpleLMSAdmin;
  if (!config || !config.cssUrl || !config.restUrl) {
    throw new Error('SimpleLMS admin configuration is missing. Reload the page; if it persists, the plugin assets may be out of date.');
  }

  const response = await fetch(config.cssUrl, { credentials: 'same-origin' });
  if (!response.ok) throw new Error(`SimpleLMS admin styles could not be loaded (HTTP ${response.status}).`);
  const adminCss = await response.text();
  const shadow = host.attachShadow({ mode: 'open' });
  const style = document.createElement('style');
  style.textContent = adminCss;
  const mount = document.createElement('div');
  mount.className = 'simple-lms-admin';
  shadow.append(style, mount);
  renderApp(mount);
}

mountAdmin().catch((error) => {
  console.error('[SimpleLMS]', error);
  showFatalError(String(error?.message || error));
});

import { useEffect, useState } from 'react';

export default function VideoPicker({ config }) {
  const [videoId, setVideoId] = useState(Number(config.videoId) || 0);
  const [videoTitle, setVideoTitle] = useState(config.videoTitle || '');
  const [search, setSearch] = useState('');
  const [results, setResults] = useState([]);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  function commit(id, title) {
    setVideoId(id);
    setVideoTitle(title);
    const input = document.getElementById('slms-lesson-video-input');
    if (input) input.value = String(id);
  }

  useEffect(() => {
    if (!config.libraryActive) return undefined;
    const controller = new AbortController();
    const timer = setTimeout(() => {
      setLoading(true);
      setError('');
      fetch(`${config.restUrl}/videos?per_page=10&search=${encodeURIComponent(search)}`, {
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': config.nonce },
        signal: controller.signal,
      })
        .then(async (response) => {
          const payload = await response.json();
          if (!response.ok) throw new Error(payload.message || 'Videos could not be loaded.');
          setResults(payload.videos || []);
          setTotal(payload.total || 0);
        })
        .catch((fetchError) => {
          if (fetchError.name !== 'AbortError') setError(fetchError.message);
        })
        .finally(() => setLoading(false));
    }, 250);
    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [search, config.libraryActive, config.restUrl, config.nonce]);

  if (!config.libraryActive) {
    return (
      <p className="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-500">
        The video library is not available on this site. Activate a video plugin to pick a lesson video.
      </p>
    );
  }

  return (
    <div className="space-y-3 text-sm">
      {videoId > 0 ? (
        <div className="rounded-lg border border-slate-200 bg-white p-3">
          <p className="font-medium text-slate-800">{videoTitle || `Video #${videoId}`}</p>
          <p className="mt-0.5 text-xs text-slate-500">Video ID {videoId}</p>
          <button
            type="button"
            onClick={() => commit(0, '')}
            className="mt-2 rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50"
          >
            Remove video
          </button>
        </div>
      ) : (
        <p className="text-xs text-slate-500">No video assigned. Search the video library below.</p>
      )}

      <input
        type="search"
        value={search}
        onChange={(event) => setSearch(event.target.value)}
        placeholder="Search videos…"
        className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-[#011638] focus:ring-2 focus:ring-[#b7c3f3]"
      />

      {error && <p className="text-xs text-red-700">{error}</p>}
      {loading && <p className="text-xs text-slate-500">Searching…</p>}

      {!loading && (
        <ul className="max-h-56 divide-y divide-slate-100 overflow-auto rounded-lg border border-slate-200 bg-white">
          {results.map((video) => (
            <li key={video.id}>
              <button
                type="button"
                onClick={() => commit(video.id, video.title)}
                className={`block w-full px-3 py-2 text-left hover:bg-slate-50 ${video.id === videoId ? 'bg-[#b7c3f3]/30' : ''}`}
              >
                <span className="block text-slate-800">{video.title}</span>
                <span className="text-xs text-slate-400">#{video.id} · {video.status}</span>
              </button>
            </li>
          ))}
          {results.length === 0 && <li className="px-3 py-2 text-xs text-slate-500">No videos found.</li>}
        </ul>
      )}
      {total > results.length && (
        <p className="text-xs text-slate-400">Showing {results.length} of {total}. Refine your search to narrow results.</p>
      )}
    </div>
  );
}
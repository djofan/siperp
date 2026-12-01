"use client";

import { setWorkerUrl } from "maplibre-gl";

// MapLibre 6 ships its worker separately. Let Next emit a versioned same-origin
// asset instead of guessing a worker URL relative to an application chunk.
setWorkerUrl(new URL("maplibre-gl/dist/maplibre-gl-worker.mjs", import.meta.url).href);

export { Map, Marker, Popup, NavigationControl, LngLatBounds } from "maplibre-gl";

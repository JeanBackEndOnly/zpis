import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Talks to the HID DigitalPersona local agent (installed with the
 * "HID Authentication Device Client" / "DigitalPersona Lite Client") through
 * the DigitalPersona WebSdk. A browser cannot read a USB fingerprint reader
 * directly, so that agent must be running on the PC.
 */

const WEBSDK_URL = 'https://unpkg.com/@digitalpersona/websdk@v1';
const FINGERPRINT_URL = 'https://unpkg.com/@digitalpersona/fingerprint@v1';
const DETECT_TIMEOUT_MS = 6000;

interface DeviceEvent {
  deviceUid: string;
}
interface SamplesEvent {
  deviceUid: string;
  sampleFormat: number;
  samples: string; // JSON string: array of base64url strings
}
interface QualityEvent {
  deviceUid: string;
  quality: number;
}

interface FingerprintApi {
  onDeviceConnected?: (e: DeviceEvent) => void;
  onDeviceDisconnected?: (e: DeviceEvent) => void;
  onCommunicationFailed?: () => void;
  onSamplesAcquired?: (e: SamplesEvent) => void;
  onQualityReported?: (e: QualityEvent) => void;
  enumerateDevices(): Promise<string[]>;
  startAcquisition(sampleFormat: number, deviceUid?: string): Promise<void>;
  stopAcquisition(deviceUid?: string): Promise<void>;
}

interface FingerprintGlobal {
  WebApi: new () => FingerprintApi;
  SampleFormat: { PngImage: number };
  QualityCode: Record<number, string>;
  b64UrlTo64(value: string): string;
}

declare global {
  interface Window {
    Fingerprint?: FingerprintGlobal;
  }
}

export type ReaderStatus =
  | 'loading' // loading the SDK scripts / looking for the reader
  | 'sdk-error' // the SDK scripts could not be downloaded
  | 'no-agent' // the local DigitalPersona/HID agent is not running or not installed
  | 'no-device' // the agent is running but no reader was found
  | 'ready' // reader found, not capturing
  | 'capturing'; // waiting for a finger

export interface Capture {
  image: string; // data URL, for showing the scan
  raw: string; // plain base64 PNG, for sending to the server
  quality: string;
  at: Date;
}

function loadScript(src: string): Promise<void> {
  return new Promise((resolve, reject) => {
    const existing = document.querySelector<HTMLScriptElement>(`script[src="${src}"]`);
    if (existing) {
      if (existing.dataset.loaded === 'true') return resolve();
      existing.addEventListener('load', () => resolve());
      existing.addEventListener('error', () => reject(new Error(`Could not load ${src}`)));
      return;
    }
    const script = document.createElement('script');
    script.src = src;
    script.async = false;
    script.onload = () => {
      script.dataset.loaded = 'true';
      resolve();
    };
    script.onerror = () => reject(new Error(`Could not load ${src}`));
    document.head.appendChild(script);
  });
}

function withTimeout<T>(promise: Promise<T>, ms: number): Promise<T> {
  return new Promise((resolve, reject) => {
    const timer = setTimeout(() => reject(new Error('timeout')), ms);
    promise.then(
      (value) => {
        clearTimeout(timer);
        resolve(value);
      },
      (err) => {
        clearTimeout(timer);
        reject(err);
      },
    );
  });
}

export function useFingerprintReader() {
  const apiRef = useRef<FingerprintApi | null>(null);
  const [status, setStatus] = useState<ReaderStatus>('loading');
  const [devices, setDevices] = useState<string[]>([]);
  const [captures, setCaptures] = useState<Capture[]>([]);
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    let cancelled = false;

    async function init() {
      try {
        await loadScript(WEBSDK_URL);
        await loadScript(FINGERPRINT_URL);
      } catch {
        if (!cancelled) setStatus('sdk-error');
        return;
      }
      if (cancelled) return;

      const sdk = window.Fingerprint;
      if (!sdk) {
        setStatus('sdk-error');
        return;
      }

      const api = new sdk.WebApi();
      apiRef.current = api;

      api.onCommunicationFailed = () => {
        if (!cancelled) setStatus('no-agent');
      };
      api.onDeviceConnected = (e) => {
        if (cancelled) return;
        setDevices((prev) => (prev.includes(e.deviceUid) ? prev : [...prev, e.deviceUid]));
        setStatus((prev) => (prev === 'capturing' ? prev : 'ready'));
      };
      api.onDeviceDisconnected = (e) => {
        if (cancelled) return;
        setDevices((prev) => prev.filter((id) => id !== e.deviceUid));
      };
      api.onSamplesAcquired = (e) => {
        if (cancelled) return;
        try {
          const samples = JSON.parse(e.samples) as string[];
          const raw = sdk.b64UrlTo64(samples[0]);
          const next: Capture = { image: `data:image/png;base64,${raw}`, raw, quality: 'Good', at: new Date() };
          setCaptures((prev) => [...prev, next]);
        } catch {
          // ignore a malformed sample, the next scan will replace it
        }
      };
      api.onQualityReported = (e) => {
        if (cancelled) return;
        const quality = sdk.QualityCode[e.quality] ?? String(e.quality);
        setCaptures((prev) => (prev.length ? [...prev.slice(0, -1), { ...prev[prev.length - 1], quality }] : prev));
      };

      try {
        const found = await withTimeout(api.enumerateDevices(), DETECT_TIMEOUT_MS);
        if (cancelled) return;
        setDevices(found);
        setStatus(found.length ? 'ready' : 'no-device');
      } catch {
        // enumerateDevices never answers when the agent is not running
        if (!cancelled) setStatus('no-agent');
      }
    }

    void init();

    return () => {
      cancelled = true;
      const api = apiRef.current;
      if (api) {
        api.onCommunicationFailed = undefined;
        api.onDeviceConnected = undefined;
        api.onDeviceDisconnected = undefined;
        api.onSamplesAcquired = undefined;
        api.onQualityReported = undefined;
        api.stopAcquisition().catch(() => undefined);
      }
      apiRef.current = null;
    };
  }, [attempt]);

  const start = useCallback(async () => {
    const api = apiRef.current;
    const sdk = window.Fingerprint;
    if (!api || !sdk) return;
    setCaptures([]);
    try {
      await api.startAcquisition(sdk.SampleFormat.PngImage);
      setStatus('capturing');
    } catch {
      setStatus('no-agent');
    }
  }, []);

  const stop = useCallback(async () => {
    try {
      await apiRef.current?.stopAcquisition();
    } catch {
      // nothing to stop
    }
    setStatus((prev) => (prev === 'capturing' ? 'ready' : prev));
  }, []);

  const retry = useCallback(() => {
    setStatus('loading');
    setDevices([]);
    setCaptures([]);
    setAttempt((n) => n + 1);
  }, []);

  // If the reader is unplugged while ready/capturing, report it as missing
  const effectiveStatus: ReaderStatus =
    (status === 'ready' || status === 'capturing') && devices.length === 0 ? 'no-device' : status;

  return { status: effectiveStatus, devices, captures, start, stop, retry };
}
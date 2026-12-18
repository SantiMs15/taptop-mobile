/**
 * Tips del Inicio: acordeón de un solo abierto. Al abrir un tip, su medio (imagen o video 9:16) entra
 * en el marco de la derecha enfocándose desde un desenfoque. Al cerrar el abierto queda el último medio.
 * Videos: reproduce solo el activo y solo mientras la sección está en pantalla. Arrancan sin sonido; si el
 * video trae audio, un botón lo activa (y queda activado para los demás) y aparece el volumen, que empieza
 * en el 25 % del volumen del dispositivo. iPhone no deja cambiar video.volume: ahí el audio pasa por un
 * nodo de ganancia de Web Audio, con la sesión de audio en 'playback' para que el modo silencio no lo calle
 * (como cualquier video). Con movimiento reducido no arranca solo. El botón de pausa detiene o reanuda
 * (WCAG 2.2.2).
 * Sin JavaScript, el CSS (.no-js) deja todos los tips abiertos y los videos muestran su portada.
 */
(function () {
  'use strict';

  var root = document.querySelector('[data-tips-accordion]');
  if (!root) {
    return;
  }
  var items = Array.prototype.slice.call(root.querySelectorAll('[data-tips-item]'));
  var media = Array.prototype.slice.call(root.querySelectorAll('[data-tips-media]'));
  var playButton = root.querySelector('[data-tips-play]');
  var soundButton = root.querySelector('[data-tips-sound]');
  var volumeBox = root.querySelector('[data-tips-volume]');
  var volumeInput = volumeBox ? volumeBox.querySelector('input') : null;
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  var active = media.filter(function (element) {
    return element.classList.contains('is-active');
  })[0] || null;
  var inView = !('IntersectionObserver' in window);
  var userPaused = reduceMotion.matches;
  var soundOn = false;
  var volume = volumeInput ? Number(volumeInput.value) / 100 : 0.25;
  // iOS ignora video.volume (siempre lee 1): ahí el volumen va por Web Audio (ganancia).
  var canSetVolume = (function () {
    var probe = document.createElement('video');
    probe.volume = 0.5;
    return probe.volume === 0.5;
  })();
  var AudioContextClass = window.AudioContext || window.webkitAudioContext;
  var useGain = !canSetVolume && !!AudioContextClass;
  var audioContext = null;
  var gainNode = null;
  var routed = [];

  // Solo con sonido activado (tras un toque): el contexto de audio debe nacer de un gesto del usuario.
  function routeThroughGain(video) {
    if (!useGain) {
      return;
    }
    try {
      if (!audioContext) {
        if (navigator.audioSession) {
          navigator.audioSession.type = 'playback';
        }
        audioContext = new AudioContextClass();
        gainNode = audioContext.createGain();
        gainNode.connect(audioContext.destination);
      }
      if (routed.indexOf(video) === -1) {
        audioContext.createMediaElementSource(video).connect(gainNode);
        routed.push(video);
      }
      if (audioContext.state === 'suspended') {
        audioContext.resume();
      }
    } catch (error) {
      // Sin Web Audio el video igual suena, al volumen del teléfono.
      useGain = false;
    }
  }

  function isVideo(element) {
    return !!element && element.tagName === 'VIDEO';
  }

  function sync() {
    var playing = isVideo(active) && inView && !userPaused;
    media.forEach(function (element) {
      if (!isVideo(element)) {
        return;
      }
      element.muted = !(element === active && soundOn);
      if (canSetVolume) {
        element.volume = volume;
      } else if (element === active && soundOn && element.hasAttribute('data-tips-audio')) {
        routeThroughGain(element);
      }
      if (element === active && playing) {
        var attempt = element.play();
        if (attempt && typeof attempt.catch === 'function') {
          attempt.catch(function () {});
        }
      } else if (!element.paused) {
        element.pause();
      }
    });
    if (playButton) {
      playButton.hidden = !isVideo(active);
      playButton.classList.toggle('is-paused', !playing);
      playButton.setAttribute('aria-label', playing ? 'Pausar video' : 'Reproducir video');
    }
    var hasAudio = isVideo(active) && active.hasAttribute('data-tips-audio');
    if (soundButton) {
      soundButton.hidden = !hasAudio;
      soundButton.classList.toggle('is-on', soundOn);
      soundButton.setAttribute('aria-label', soundOn ? 'Silenciar video' : 'Activar sonido');
    }
    if (gainNode) {
      gainNode.gain.value = soundOn ? volume : 0;
    }
    if (volumeBox) {
      volumeBox.hidden = !(hasAudio && soundOn && (canSetVolume || useGain));
    }
  }

  function paintVolume() {
    if (!volumeInput) {
      return;
    }
    volumeInput.style.setProperty('--fill', volumeInput.value + '%');
    volumeInput.setAttribute('aria-valuetext', volumeInput.value + ' %');
  }

  function showMedia(index) {
    var match = media.filter(function (element) {
      return element.getAttribute('data-tips-media') === String(index);
    })[0];
    if (!match || match === active) {
      return;
    }
    media.forEach(function (element) {
      element.classList.toggle('is-active', element === match);
    });
    // El video que sale vuelve al inicio: al abrir otra vez su tip arranca desde el principio.
    if (isVideo(active)) {
      active.pause();
      active.currentTime = 0;
    }
    active = match;
    sync();
  }

  function setOpen(item, open) {
    item.classList.toggle('is-open', open);
    item.querySelector('[data-tips-toggle]').setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  items.forEach(function (item, index) {
    item.querySelector('[data-tips-toggle]').addEventListener('click', function () {
      var wasOpen = item.classList.contains('is-open');
      items.forEach(function (other) {
        setOpen(other, false);
      });
      if (!wasOpen) {
        setOpen(item, true);
        showMedia(index);
      }
    });
  });

  if (playButton) {
    playButton.addEventListener('click', function () {
      userPaused = !playButton.classList.contains('is-paused');
      sync();
    });
  }

  if (soundButton) {
    soundButton.addEventListener('click', function () {
      soundOn = !soundOn;
      // Activar el sonido es pedir verlo: si estaba en pausa, sigue.
      if (soundOn) {
        userPaused = false;
      }
      sync();
    });
  }

  if (volumeInput) {
    paintVolume();
    volumeInput.addEventListener('input', function () {
      volume = Number(volumeInput.value) / 100;
      paintVolume();
      if (isVideo(active) && canSetVolume) {
        active.volume = volume;
      }
      if (gainNode) {
        gainNode.gain.value = volume;
      }
    });
  }

  if ('IntersectionObserver' in window) {
    new IntersectionObserver(function (entries) {
      inView = entries[0].isIntersecting;
      sync();
    }, { threshold: 0.25 }).observe(root);
  }
  sync();
})();

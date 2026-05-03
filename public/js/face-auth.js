(function () {
    'use strict';

    function $(root, selector) {
        return root.querySelector(selector);
    }

    function setText(node, text) {
        if (node) {
            node.textContent = text;
        }
    }

    function delay(ms) {
        return new Promise(function (resolve) {
            window.setTimeout(resolve, ms);
        });
    }

    function withTimeout(promise, timeoutMs, fallbackValue) {
        return Promise.race([
            promise,
            new Promise(function (resolve) {
                window.setTimeout(function () {
                    resolve(fallbackValue);
                }, timeoutMs);
            })
        ]);
    }

    function withRejectTimeout(promise, timeoutMs, message) {
        return Promise.race([
            promise,
            rejectAfter(timeoutMs, message)
        ]);
    }

    function rejectAfter(timeoutMs, message) {
        return new Promise(function (resolve, reject) {
            window.setTimeout(function () {
                var error = new Error(message);
                error.name = 'CameraTimeoutError';
                reject(error);
            }, timeoutMs);
        });
    }

    function redirectSoon(url, delayMs) {
        window.setTimeout(function () {
            window.location.href = url;
        }, delayMs || 0);
    }

    function jsonPost(url, csrfToken, body, timeoutMs) {
        return new Promise(function (resolve, reject) {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', url, true);
            xhr.timeout = timeoutMs || 6500;
            xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

            if (body) {
                xhr.setRequestHeader('Content-Type', 'application/json');
            }

            xhr.onload = function () {
                var payload = {};

                try {
                    payload = JSON.parse(xhr.responseText || '{}');
                } catch (error) {
                    reject(new Error('Reponse serveur invalide.'));
                    return;
                }

                if (xhr.status < 200 || xhr.status >= 300 || !payload.success) {
                    var requestError = new Error(payload.message || 'Operation faciale impossible.');
                    requestError.status = xhr.status;
                    requestError.payload = payload;
                    reject(requestError);
                    return;
                }

                resolve(payload);
            };

            xhr.onerror = function () {
                reject(new Error('Connexion au serveur impossible.'));
            };

            xhr.ontimeout = function () {
                reject(new Error('Verification trop longue. Reessayez ou utilisez la connexion email.'));
            };

            xhr.send(body ? JSON.stringify(body) : null);
        });
    }

    function refreshCsrfToken(url) {
        return new Promise(function (resolve, reject) {
            var xhr = new XMLHttpRequest();
            xhr.open('GET', url, true);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

            xhr.onload = function () {
                var payload = {};

                try {
                    payload = JSON.parse(xhr.responseText || '{}');
                } catch (error) {
                    reject(new Error('Jeton de securite impossible a renouveler.'));
                    return;
                }

                if (xhr.status < 200 || xhr.status >= 300 || !payload.success || !payload.token) {
                    reject(new Error(payload.message || 'Jeton de securite impossible a renouveler.'));
                    return;
                }

                resolve(payload.token);
            };

            xhr.onerror = function () {
                reject(new Error('Connexion au serveur impossible.'));
            };

            xhr.send();
        });
    }

    function averageDescriptors(descriptors) {
        var size = descriptors[0].length;
        var average = [];
        var i;

        for (i = 0; i < size; i += 1) {
            average.push(0);
        }

        descriptors.forEach(function (descriptor) {
            descriptor.forEach(function (value, index) {
                average[index] += value;
            });
        });

        return average.map(function (value) {
            return Number((value / descriptors.length).toFixed(6));
        });
    }

    var moodLabels = {
        happy: 'Heureux',
        sad: 'Triste',
        tired: 'Fatigue',
        angry: 'Stress ou tension',
        neutral: 'Neutre'
    };

    function moodLabel(mood) {
        return moodLabels[mood] || moodLabels.neutral;
    }

    function normalizeDescriptor(descriptor) {
        return Array.prototype.slice.call(descriptor).map(function (value) {
            return Number(Number(value).toFixed(6));
        });
    }

    var initializedScanners = new WeakSet();
    var initializedModeButtons = new WeakSet();
    var scannerStopCallbacks = [];
    var faceModelsPromise = null;
    var scriptPromises = {};

    function loadScriptOnce(src, globalName) {
        if (globalName && window[globalName]) {
            return Promise.resolve();
        }

        if (scriptPromises[src]) {
            return scriptPromises[src];
        }

        scriptPromises[src] = new Promise(function (resolve, reject) {
            var existing = document.querySelector('script[src^="' + src + '"]');
            var script = existing || document.createElement('script');
            var pollTimer = null;
            var timeoutTimer = null;

            function finish() {
                if (pollTimer) {
                    window.clearInterval(pollTimer);
                }

                if (timeoutTimer) {
                    window.clearTimeout(timeoutTimer);
                }

                script.dataset.loaded = '1';
                resolve();
            }

            script.addEventListener('load', finish, { once: true });
            script.addEventListener('error', function () {
                if (pollTimer) {
                    window.clearInterval(pollTimer);
                }

                if (timeoutTimer) {
                    window.clearTimeout(timeoutTimer);
                }

                reject(new Error('Module facial indisponible.'));
            }, { once: true });

            if (!existing) {
                script.src = src;
                script.async = true;
                document.head.appendChild(script);
                return;
            }

            if (script.dataset.loaded === '1' || (globalName && window[globalName])) {
                finish();
                return;
            }

            if (globalName) {
                pollTimer = window.setInterval(function () {
                    if (window[globalName]) {
                        finish();
                    }
                }, 80);
            }

            timeoutTimer = window.setTimeout(function () {
                if (globalName && window[globalName]) {
                    finish();
                    return;
                }

                if (pollTimer) {
                    window.clearInterval(pollTimer);
                }

                reject(new Error('Module facial indisponible.'));
            }, 5000);
        }).catch(function (error) {
            delete scriptPromises[src];
            throw error;
        });

        return scriptPromises[src];
    }

    function loadFaceLibraries() {
        if (window.faceapi) {
            return Promise.resolve();
        }

        return loadScriptOnce('/vendor/face-auth/tf.min.js', 'tf')
            .then(function () {
                return delay(80);
            })
            .then(function () {
                return loadScriptOnce('/vendor/face-auth/face-api.min.js', 'faceapi');
            });
    }

    function loadFaceModels(timeoutMs) {
        if (!faceModelsPromise) {
            faceModelsPromise = loadFaceLibraries().then(function () {
                if (!window.faceapi) {
                    return false;
                }

                return withTimeout(Promise.all([
                    window.faceapi.nets.tinyFaceDetector.loadFromUri('/models/face-api'),
                    window.faceapi.nets.faceLandmark68Net.loadFromUri('/models/face-api'),
                    window.faceapi.nets.faceRecognitionNet.loadFromUri('/models/face-api')
                ]), timeoutMs || 6500, null);
            }).then(function (result) {
                if (!result) {
                    faceModelsPromise = null;
                    return false;
                }

                return true;
            }).catch(function () {
                faceModelsPromise = null;
                return false;
            });
        }

        return faceModelsPromise;
    }

    function isLocalhost(hostname) {
        return hostname === 'localhost'
            || hostname === '127.0.0.1'
            || hostname === '[::1]';
    }

    function normalizeCameraError(error) {
        if (error && (error.name === 'NotAllowedError' || error.name === 'PermissionDeniedError')) {
            return new Error('Autorisation webcam refusee. Autorisez la camera dans le navigateur.');
        }

        if (error && (error.name === 'NotFoundError' || error.name === 'DevicesNotFoundError')) {
            return new Error('Aucune webcam detectee. Branchez ou activez une camera, puis reessayez.');
        }

        if (error && (error.name === 'NotReadableError' || error.name === 'TrackStartError')) {
            return new Error('La webcam est deja utilisee par une autre application. Fermez-la puis reessayez.');
        }

        if (error && error.name === 'AbortError') {
            return new Error('Activation webcam interrompue. Reessayez dans quelques secondes.');
        }

        if (error && error.name === 'CameraTimeoutError') {
            return new Error(error.message);
        }

        return error instanceof Error ? error : new Error('Impossible d activer la webcam.');
    }

    function getMediaStream(timeoutMs) {
        var mediaDevices = navigator.mediaDevices;
        var secureContext = window.isSecureContext || isLocalhost(window.location.hostname);

        if (!secureContext) {
            return Promise.reject(new Error('Votre navigateur bloque la webcam sur cette adresse. Ouvrez MindSphere avec http://127.0.0.1:8000 ou en HTTPS.'));
        }

        if (!mediaDevices || !mediaDevices.getUserMedia) {
            return Promise.reject(new Error('Votre navigateur ne permet pas l acces webcam. Utilisez Chrome, Edge ou Firefox a jour.'));
        }

        function requestCamera(constraints) {
            return Promise.race([
                mediaDevices.getUserMedia(constraints),
                rejectAfter(timeoutMs || 12000, 'Aucune reponse du navigateur. Cliquez sur Autoriser pour la camera, puis reessayez.')
            ]);
        }

        return requestCamera({
            video: {
                facingMode: 'user',
                width: { ideal: 640 },
                height: { ideal: 480 }
            },
            audio: false
        }).catch(function (error) {
            if (error && (error.name === 'NotAllowedError' || error.name === 'PermissionDeniedError')) {
                throw normalizeCameraError(error);
            }

            if (error && error.name === 'CameraTimeoutError') {
                throw normalizeCameraError(error);
            }

            return requestCamera({ video: true, audio: false }).catch(function (fallbackError) {
                throw normalizeCameraError(fallbackError);
            });
        });
    }

    function waitForVideo(video) {
        return new Promise(function (resolve, reject) {
            var done = false;
            var timeout = window.setTimeout(function () {
                if (!done) {
                    done = true;
                    reject(new Error('La camera ne donne pas d image. Verifiez l autorisation webcam.'));
                }
            }, 6000);

            function finish() {
                if (done) {
                    return;
                }

                if (video.videoWidth > 0 && video.videoHeight > 0) {
                    done = true;
                    window.clearTimeout(timeout);
                    resolve();
                    return;
                }

                window.requestAnimationFrame(finish);
            }

            video.addEventListener('loadedmetadata', finish, { once: true });
            video.addEventListener('canplay', finish, { once: true });
            finish();
        });
    }

    function playVideo(video) {
        try {
            var result = video.play();

            if (result && typeof result.then === 'function') {
                return result.then(function () {});
            }
        } catch (error) {
            return Promise.resolve();
        }

        return Promise.resolve();
    }

    function captureDescriptor(video, canvas) {
        var width = 16;
        var height = 8;
        var drawWidth = Math.max(1, Math.round(video.getBoundingClientRect().width || video.videoWidth || 320));
        var drawHeight = Math.max(1, Math.round(video.getBoundingClientRect().height || video.videoHeight || 240));
        var context;
        var sampleCanvas = document.createElement('canvas');
        var sampleContext;
        var pixels;
        var values = [];
        var mean;
        var variance;
        var deviation;
        var i;

        canvas.width = drawWidth;
        canvas.height = drawHeight;
        context = canvas.getContext('2d');
        context.clearRect(0, 0, drawWidth, drawHeight);
        context.drawImage(video, 0, 0, drawWidth, drawHeight);

        sampleCanvas.width = width;
        sampleCanvas.height = height;
        sampleContext = sampleCanvas.getContext('2d');
        sampleContext.drawImage(video, 0, 0, width, height);
        pixels = sampleContext.getImageData(0, 0, width, height).data;

        for (i = 0; i < pixels.length; i += 4) {
            values.push((pixels[i] * 0.299 + pixels[i + 1] * 0.587 + pixels[i + 2] * 0.114) / 255);
        }

        mean = values.reduce(function (sum, value) { return sum + value; }, 0) / values.length;
        variance = values.reduce(function (sum, value) { return sum + Math.pow(value - mean, 2); }, 0) / values.length;
        deviation = Math.sqrt(variance) || 1;

        return values.map(function (value) {
            return Number(((value - mean) / deviation).toFixed(6));
        });
    }

    function drawVideoFrame(video, canvas) {
        var drawWidth = Math.max(1, Math.round(video.getBoundingClientRect().width || video.videoWidth || 320));
        var drawHeight = Math.max(1, Math.round(video.getBoundingClientRect().height || video.videoHeight || 240));
        var context;

        canvas.width = drawWidth;
        canvas.height = drawHeight;
        context = canvas.getContext('2d');
        context.clearRect(0, 0, drawWidth, drawHeight);
        context.drawImage(video, 0, 0, drawWidth, drawHeight);
    }

    function detectFaceDescriptor(video, inputSize, scoreThreshold, timeoutMs) {
        return withTimeout(window.faceapi
            .detectSingleFace(video, new window.faceapi.TinyFaceDetectorOptions({
                inputSize: inputSize,
                scoreThreshold: scoreThreshold
            }))
            .withFaceLandmarks()
            .withFaceDescriptor(), timeoutMs || 2500, null);
    }

    function captureFaceApiDescriptor(video, canvas, attempt, maxAttempts, isLogin) {
        var settings = isLogin ? [
            { inputSize: 320, scoreThreshold: 0.18, timeout: 850 },
            { inputSize: 224, scoreThreshold: 0.14, timeout: 700 },
            { inputSize: 416, scoreThreshold: 0.22, timeout: 950 }
        ] : [
            { inputSize: 416, scoreThreshold: 0.35 },
            { inputSize: 320, scoreThreshold: 0.28 },
            { inputSize: 224, scoreThreshold: 0.22 },
            { inputSize: 512, scoreThreshold: 0.22 }
        ];
        var index = 0;

        drawVideoFrame(video, canvas);

        function tryNextSetting() {
            var setting = settings[index];

            return detectFaceDescriptor(video, setting.inputSize, setting.scoreThreshold, setting.timeout).then(function (detection) {
                if (detection && detection.descriptor) {
                    return normalizeDescriptor(detection.descriptor);
                }

                index += 1;

                if (index < settings.length) {
                    return tryNextSetting();
                }

                if ((attempt || 1) < (maxAttempts || 4)) {
                    return delay(isLogin ? 80 : 300).then(function () {
                        return captureFaceApiDescriptor(video, canvas, (attempt || 1) + 1, maxAttempts, isLogin);
                    });
                }

                throw new Error(isLogin
                    ? 'Visage difficile a lire. Centrez votre visage, ajoutez un peu de lumiere, puis reessayez.'
                    : 'Aucun visage detecte. Approchez-vous un peu, regardez la camera, puis reessayez.');
            });
        }

        return tryNextSetting();
    }

    function createScanner(root) {
        if (initializedScanners.has(root)) {
            return;
        }

        initializedScanners.add(root);
        root.dataset.faceAuthReady = '1';

        var video = $(root, '[data-face-video]');
        var canvas = $(root, '[data-face-canvas]');
        var status = $(root, '[data-face-status]');
        var loader = $(root, '[data-face-loader]');
        var progress = $(root, '[data-face-progress]');
        var progressBar = $(root, '[data-face-progress-bar]');
        var progressText = $(root, '[data-face-progress-text]');
        var primaryButton = $(root, '[data-face-primary]');
        var stopButton = $(root, '[data-face-stop]');
        var deleteButton = $(root, '[data-face-delete]');
        var emailInput = $(root, '[data-face-email]');
        var mode = root.dataset.faceMode || 'login';
        var endpoint = root.dataset.faceEndpoint;
        var deleteEndpoint = root.dataset.faceDeleteEndpoint;
        var tokenEndpoint = root.dataset.faceTokenEndpoint;
        var deleteTokenEndpoint = root.dataset.faceDeleteTokenEndpoint;
        var csrfToken = root.dataset.faceCsrfToken;
        var deleteCsrfToken = root.dataset.faceDeleteCsrfToken;
        var advancedFaceApi = root.dataset.faceAdvanced === '1';
        var stream = null;
        var stopped = true;
        var scanStarted = false;

        function setStatus(message, type) {
            setText(status, message);

            if (status) {
                status.dataset.state = type || '';
            }
        }

        function setBusy(busy) {
            root.classList.toggle('is-processing', busy);

            if (loader) {
                loader.hidden = !busy;
            }

            if (progress) {
                progress.hidden = !busy;
            }
        }

        function setProgress(percent, message) {
            var value = Math.max(0, Math.min(100, Math.round(percent)));

            if (progressBar) {
                progressBar.style.width = value + '%';
                progressBar.setAttribute('aria-valuenow', String(value));
            }

            setText(progressText, message || value + '%');
        }

        function postWithFreshToken(url, token, tokenRefreshUrl, body, assignToken, timeoutMs) {
            return jsonPost(url, token, body, timeoutMs).catch(function (error) {
                if (error.status !== 403 || !tokenRefreshUrl) {
                    throw error;
                }

                setStatus('Session securisee actualisee...');

                return refreshCsrfToken(tokenRefreshUrl).then(function (freshToken) {
                    assignToken(freshToken);
                    return jsonPost(url, freshToken, body, timeoutMs);
                });
            });
        }

        function stopCamera() {
            stopped = true;

            if (stream) {
                stream.getTracks().forEach(function (track) {
                    track.stop();
                });
                stream = null;
            }

            if (video) {
                video.pause();
                video.srcObject = null;
            }

            if (canvas) {
                canvas.getContext('2d').clearRect(0, 0, canvas.width, canvas.height);
            }

            if (stopButton) {
                stopButton.disabled = true;
            }

            if (primaryButton) {
                primaryButton.disabled = false;
            }

            setBusy(false);
        }

        scannerStopCallbacks.push(stopCamera);

        function captureThreeDescriptors(useFaceApi) {
            var descriptors = [];
            var totalCaptures = mode === 'login' ? 1 : 5;

            function next(index) {
                if (stopped) {
                    throw new Error('Operation annulee.');
                }

                setStatus('Scan visage ' + index + '/' + totalCaptures + '...');
                setProgress(35 + ((index - 1) / totalCaptures) * 35, 'Visage ' + index + '/' + totalCaptures);

                return (useFaceApi ? captureFaceApiDescriptor(video, canvas, 1, mode === 'login' ? 1 : 4, mode === 'login') : Promise.resolve(captureDescriptor(video, canvas)))
                    .then(function (descriptor) {
                        descriptors.push(descriptor);

                        if (index >= totalCaptures) {
                            return {
                                model: useFaceApi ? 'face-api' : 'pixel-grid',
                                descriptor: averageDescriptors(descriptors),
                                descriptors: descriptors
                            };
                        }

                        return delay(mode === 'login' ? 220 : 450).then(function () {
                            return next(index + 1);
                        });
                    });
            }

            return next(1);
        }

        function showLoginFailure(error) {
            var message = error && error.message ? error.message : '';

            if (message.indexOf('reenregistre') !== -1 || message.indexOf('activee') !== -1) {
                setProgress(100, 'Erreur');
                setStatus(message, 'error');
                return;
            }

            setProgress(100, 'Visage non reconnu');
            setStatus('Visage non reconnu. Utilisez la connexion email ou reessayez.', 'error');
        }

        function startFlow() {
            stopped = false;
            scanStarted = false;
            if (mode === 'login' && emailInput && !emailInput.value.trim()) {
                setProgress(0, '');
                setStatus('Saisissez votre email avant d activer la webcam.', 'error');
                emailInput.focus();
                return;
            }

            primaryButton.disabled = true;
            setBusy(true);
            setProgress(5, 'Preparation');
            setStatus('Ouverture de la camera...');

            getMediaStream(12000)
                .then(function (mediaStream) {
                    if (stopped) {
                        mediaStream.getTracks().forEach(function (track) { track.stop(); });
                        throw new Error('Operation annulee.');
                    }

                    stream = mediaStream;
                    video.muted = true;
                    video.autoplay = true;
                    video.setAttribute('playsinline', 'playsinline');
                    video.srcObject = stream;

                    return waitForVideo(video);
                })
                .then(function () {
                    return playVideo(video);
                })
                .then(function () {
                    if (stopButton) {
                        stopButton.disabled = false;
                    }

                    setProgress(25, 'Camera active');
                    if (!advancedFaceApi) {
                        setStatus('Camera active. Scan facial rapide...');
                        return false;
                    }

                    setStatus('Chargement du module biométrique sécurisé...');
                    return delay(80).then(function () {
                        return loadFaceModels(mode === 'login' ? 6500 : 10000);
                    });
                })
                .then(function (useFaceApi) {
                    if (advancedFaceApi && !useFaceApi) {
                        throw new Error('Module biométrique indisponible. Rechargez la page puis reessayez.');
                    }

                    setProgress(30, 'Scan visage');
                    setStatus(useFaceApi ? 'Scan du visage en cours. Regardez la camera...' : 'Scan facial rapide. Ne bougez pas...');
                    scanStarted = true;
                    return delay(mode === 'login' ? 260 : 1200).then(function () {
                        return withRejectTimeout(
                            captureThreeDescriptors(useFaceApi),
                            mode === 'login' ? 4200 : 16000,
                            mode === 'login'
                                ? 'Visage non reconnu. Utilisez la connexion email ou reessayez.'
                                : 'Detection trop longue. Reessayez avec plus de lumiere.'
                        );
                    });
                })
                .then(function (facePayload) {
                    if (stopped) {
                        throw new Error('Operation annulee.');
                    }

                    if (mode === 'login' && emailInput) {
                        facePayload.email = emailInput.value.trim();
                    }

                    setProgress(78, mode === 'enroll' ? 'Enregistrement en cours' : 'Verification visage');
                    setStatus(mode === 'enroll' ? 'Enregistrement du visage...' : 'Verification du visage...');
                    return postWithFreshToken(endpoint, csrfToken, tokenEndpoint, facePayload, function (freshToken) {
                        csrfToken = freshToken;
                        root.dataset.faceCsrfToken = freshToken;
                    }, mode === 'login' ? 3500 : 6500);
                })
                .then(function (payload) {
                    if (stopped) {
                        throw new Error('Operation annulee.');
                    }

                    setProgress(mode === 'enroll' ? 100 : 84, mode === 'enroll' ? 'Visage enregistre avec succes' : 'Visage reconnu');
                    setStatus(payload.message || 'Operation reussie.', 'success');

                    if (payload.redirect) {
                        if (mode === 'login' && typeof window.detectUserEmotion === 'function') {
                            setProgress(88, 'Scan emotion');
                            setStatus('Visage reconnu. Detection de l humeur...');

                            var emotionPromise = window.detectUserEmotion({
                                video: video,
                                stream: stream,
                                quick: true,
                                scanEndpoint: '/gamification/emotion-scanner/save',
                                moodEndpoint: '/api/gamification/mood',
                            }).catch(function () {
                                return null;
                            });

                            return withTimeout(emotionPromise, 850, null).then(function (result) {
                                if (result && result.mood) {
                                    setProgress(96, 'Emotion detectee');
                                    setStatus('Humeur detectee : ' + (result.label || moodLabel(result.mood)), 'success');
                                } else {
                                    setProgress(96, 'Connexion');
                                    setStatus('Connexion reussie. Ouverture du tableau de bord...', 'success');
                                }

                                stopCamera();
                                redirectSoon(payload.redirect, result && result.mood ? 650 : 180);
                            });
                        }

                        redirectSoon(payload.redirect, 0);
                        return;
                    }

                    window.setTimeout(stopCamera, 900);
                })
                .catch(function (error) {
                    if (error.message === 'Operation annulee.') {
                        setProgress(0, 'Annule');
                        setStatus('Operation annulee. Camera arretee.');
                    } else if (
                        mode === 'login'
                        && (
                            error.status === 401
                            || (error.message && error.message.indexOf('Visage non reconnu') !== -1)
                            || (scanStarted && error.message && error.message.indexOf('Visage difficile') !== -1)
                            || (scanStarted && error.message && error.message.indexOf('Aucun visage detecte') !== -1)
                            || (error.message && error.message.indexOf('Verification trop longue') !== -1)
                        )
                    ) {
                        showLoginFailure(error);
                    } else {
                        setProgress(100, 'Erreur');
                        setStatus(error.message || 'Erreur de reconnaissance faciale.', 'error');
                    }

                    stopCamera();
                });
        }

        if (primaryButton) {
            primaryButton.addEventListener('click', startFlow);
        }

        if (stopButton) {
            stopButton.disabled = true;
            stopButton.addEventListener('click', function () {
                stopCamera();
                setProgress(0, '');
                setStatus('Operation annulee. Camera arretee.');
            });
        }

        if (deleteButton && deleteEndpoint) {
            deleteButton.addEventListener('click', function () {
                deleteButton.disabled = true;
                postWithFreshToken(deleteEndpoint, deleteCsrfToken, deleteTokenEndpoint, null, function (freshToken) {
                    deleteCsrfToken = freshToken;
                    root.dataset.faceDeleteCsrfToken = freshToken;
                })
                    .then(function (payload) {
                        setStatus(payload.message || 'Connexion faciale desactivee.', 'success');
                        root.dataset.faceEnrolled = '0';
                    })
                    .catch(function (error) {
                        setStatus(error.message || 'Suppression impossible.', 'error');
                        deleteButton.disabled = false;
                    });
            });
        }

        window.addEventListener('beforeunload', stopCamera);
    }

    function initFaceAuth() {
        document.querySelectorAll('[data-face-auth]').forEach(createScanner);

        document.querySelectorAll('[data-login-mode]').forEach(function (button) {
            if (initializedModeButtons.has(button)) {
                return;
            }

            initializedModeButtons.add(button);
            button.dataset.loginModeReady = '1';
            button.addEventListener('click', function () {
                var mode = button.dataset.loginMode;

                document.querySelectorAll('[data-login-panel]').forEach(function (panel) {
                    panel.hidden = panel.dataset.loginPanel !== mode;
                });

                if (mode === 'face') {
                    document.querySelectorAll('[data-face-auth][data-face-mode="login"]').forEach(function (scanner) {
                        var status = scanner.querySelector('[data-face-status]');
                        setText(status, 'Pret. Cliquez sur Activer la webcam pour demarrer.');
                    });
                }

                document.querySelectorAll('[data-login-mode]').forEach(function (item) {
                    item.classList.toggle('active', item === button);
                });
            });
        });
    }

    document.addEventListener('DOMContentLoaded', initFaceAuth);
    document.addEventListener('turbo:load', initFaceAuth);
    document.addEventListener('turbo:before-cache', function () {
        scannerStopCallbacks.forEach(function (stopCamera) {
            stopCamera();
        });
        scannerStopCallbacks = [];
    });
    initFaceAuth();
}());

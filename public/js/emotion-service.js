(function () {
    'use strict';

    var MODEL_URL = '/models/face-api';
    var VALID_MOODS = ['happy', 'sad', 'tired', 'angry', 'neutral'];
    var modelsLoaded = false;
    var MOOD_LABELS = {
        happy: 'Heureux',
        sad: 'Triste',
        tired: 'Fatigue',
        angry: 'Stress ou tension',
        neutral: 'Neutre'
    };

    function delay(ms) {
        return new Promise(function (resolve) {
            window.setTimeout(resolve, ms);
        });
    }

    function withTimeout(promise, timeoutMs) {
        return Promise.race([
            promise,
            new Promise(function (resolve) {
                window.setTimeout(function () {
                    resolve(null);
                }, timeoutMs);
            }),
        ]);
    }

    function detectWithRetries(video, optionsOverride) {
        var options = optionsOverride || [
            { inputSize: 416, scoreThreshold: 0.25, timeout: 2400 },
            { inputSize: 320, scoreThreshold: 0.18, timeout: 2200 },
            { inputSize: 224, scoreThreshold: 0.12, timeout: 2000 },
        ];
        var index = 0;

        function next() {
            var option = options[index];

            return withTimeout(
                window.faceapi
                    .detectSingleFace(video, new window.faceapi.TinyFaceDetectorOptions({
                        inputSize: option.inputSize,
                        scoreThreshold: option.scoreThreshold,
                    }))
                    .withFaceLandmarks()
                    .withFaceExpressions(),
                option.timeout
            ).then(function (detection) {
                if (detection || index >= options.length - 1) {
                    return detection;
                }

                index += 1;
                return next();
            });
        }

        return next();
    }

    function bestExpression(expressions) {
        return Object.keys(expressions || {}).reduce(function (best, key) {
            var value = Number(expressions[key] || 0);

            return value > best.score ? { name: key, score: value } : best;
        }, { name: 'neutral', score: 0 });
    }

    function distance(a, b) {
        var dx = a.x - b.x;
        var dy = a.y - b.y;

        return Math.sqrt(dx * dx + dy * dy);
    }

    function eyeOpenRatio(points) {
        if (!points || points.length < 6) {
            return 1;
        }

        var verticalLeft = distance(points[1], points[5]);
        var verticalRight = distance(points[2], points[4]);
        var horizontal = distance(points[0], points[3]) || 1;

        return (verticalLeft + verticalRight) / (2 * horizontal);
    }

    function exerciseForMood(mood) {
        var exercises = {
            happy: 'Defi elan positif : fais une activite utile puis partage une pensee positive.',
            sad: 'Journal de gratitude : ecris 3 petites choses qui t ont aide aujourd hui.',
            tired: 'Respiration 4-4-6 : inspire 4s, garde 4s, expire 6s pendant 4 minutes.',
            angry: 'Ancrage 5-4-3-2-1 : observe ton environnement et ralentis la respiration.',
            neutral: 'Check-in emotionnel : note humeur, stress et energie sur 10.'
        };

        return exercises[mood] || exercises.neutral;
    }

    function pointsForMood(mood) {
        var points = {
            happy: 20,
            sad: 15,
            tired: 10,
            angry: 10,
            neutral: 10
        };

        return points[mood] || points.neutral;
    }

    function mapDetectionToResult(detection) {
        var expression = bestExpression(detection.expressions);
        var landmarks = detection.landmarks;
        var leftEye = landmarks && landmarks.getLeftEye ? landmarks.getLeftEye() : null;
        var rightEye = landmarks && landmarks.getRightEye ? landmarks.getRightEye() : null;
        var averageEyeRatio = (eyeOpenRatio(leftEye) + eyeOpenRatio(rightEye)) / 2;
        var mood = 'neutral';
        var confidence = expression.score;

        if (averageEyeRatio < 0.18 && expression.name !== 'happy') {
            mood = 'tired';
            confidence = Math.max(0.35, 1 - averageEyeRatio * 3);
        } else if (expression.name === 'sad') {
            mood = 'sad';
        } else if (expression.name === 'angry' || expression.name === 'disgusted' || expression.name === 'fearful') {
            mood = 'angry';
        } else if (expression.name === 'happy') {
            mood = 'happy';
        }

        return {
            mood: VALID_MOODS.indexOf(mood) !== -1 ? mood : 'neutral',
            emotion: VALID_MOODS.indexOf(mood) !== -1 ? mood : 'neutral',
            confidence: Math.max(0, Math.min(1, confidence || 0)),
            points: pointsForMood(mood),
            exercise: exerciseForMood(mood)
        };
    }

    function moodLabel(mood) {
        return MOOD_LABELS[mood] || MOOD_LABELS.neutral;
    }

    function showMoodToast(mood) {
        var toast = document.createElement('div');
        toast.className = 'emotion-toast';
        toast.textContent = 'Émotion détectée : ' + mood;
        document.body.appendChild(toast);
        toast.textContent = 'Emotion detectee : ' + moodLabel(mood);

        window.setTimeout(function () {
            toast.classList.add('is-visible');
        }, 20);

        window.setTimeout(function () {
            toast.classList.remove('is-visible');
            window.setTimeout(function () {
                toast.remove();
            }, 250);
        }, 1600);
    }

    function saveMood(mood, endpoint) {
        return fetch(endpoint || '/api/gamification/mood', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ mood: mood }),
        }).then(function (response) {
            if (!response.ok) {
                return null;
            }

            return response.json();
        }).catch(function () {
            return null;
        });
    }

    function saveEmotionScan(result, endpoint) {
        return fetch(endpoint || '/gamification/emotion-scanner/save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                emotion: result.emotion,
                confidence: result.confidence,
                points: result.points,
                exercise: result.exercise,
            }),
        }).then(function (response) {
            if (!response.ok) {
                return null;
            }

            return response.json();
        }).catch(function () {
            return null;
        });
    }

    function EmotionService(options) {
        this.options = options || {};
        this.video = this.options.video || null;
        this.stream = this.options.stream || null;
        this.ownsStream = false;
    }

    EmotionService.prototype.loadModels = function () {
        if (typeof window.faceapi === 'undefined') {
            return Promise.reject(new Error('face-api.js indisponible.'));
        }

        if (modelsLoaded) {
            return Promise.resolve();
        }

        var modelPromise = Promise.all([
            window.faceapi.nets.tinyFaceDetector.loadFromUri(MODEL_URL),
            window.faceapi.nets.faceLandmark68Net.loadFromUri(MODEL_URL),
            window.faceapi.nets.faceExpressionNet.loadFromUri(MODEL_URL),
        ]).then(function () {
            modelsLoaded = true;
        });

        return this.options.quick ? withTimeout(modelPromise, 3500) : modelPromise;
    };

    EmotionService.prototype.startCamera = function () {
        var self = this;

        if (this.video && this.video.srcObject) {
            this.stream = this.video.srcObject;
            return Promise.resolve(this.stream);
        }

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            return Promise.reject(new Error('Webcam indisponible.'));
        }

        if (!this.video) {
            this.video = document.createElement('video');
            this.video.muted = true;
            this.video.autoplay = true;
            this.video.setAttribute('playsinline', 'playsinline');
            this.video.style.position = 'fixed';
            this.video.style.left = '-9999px';
            this.video.style.width = '1px';
            this.video.style.height = '1px';
            document.body.appendChild(this.video);
        }

        return navigator.mediaDevices.getUserMedia({ video: true, audio: false }).then(function (stream) {
            self.stream = stream;
            self.ownsStream = true;
            self.video.srcObject = stream;

            return self.video.play().then(function () {
                return stream;
            });
        });
    };

    EmotionService.prototype.detectEmotion = function () {
        var self = this;
        var quick = Boolean(this.options.quick);
        var detectOptions = quick ? [
            { inputSize: 224, scoreThreshold: 0.18, timeout: 1200 },
            { inputSize: 320, scoreThreshold: 0.16, timeout: 1400 }
        ] : null;

        return this.loadModels()
            .then(function () {
                return self.startCamera();
            })
            .then(function () {
                return delay(quick ? 250 : 900);
            })
            .then(function () {
                return detectWithRetries(self.video, detectOptions);
            })
            .then(function (detection) {
                if (!detection) {
                    return null;
                }

                return mapDetectionToResult(detection);
            });
    };

    EmotionService.prototype.stopCamera = function () {
        if (this.ownsStream && this.stream) {
            this.stream.getTracks().forEach(function (track) {
                track.stop();
            });
        }

        if (this.ownsStream && this.video) {
            this.video.pause();
            this.video.srcObject = null;

            if (this.video.parentNode && this.video.style.left === '-9999px') {
                this.video.remove();
            }
        }

        this.stream = null;
    };

    window.EmotionService = EmotionService;
    window.detectUserEmotion = function (options) {
        var service = new EmotionService(options || {});

        return service.detectEmotion()
            .then(function (result) {
                if (!result || !result.mood) {
                    return {
                        mood: null,
                        gamification: null,
                    };
                }

                showMoodToast(result.mood);

                return saveEmotionScan(result, options && options.scanEndpoint).then(function (payload) {
                    if (!payload) {
                        return saveMood(result.mood, options && options.moodEndpoint).then(function (fallbackPayload) {
                            return {
                                mood: result.mood,
                                label: moodLabel(result.mood),
                                emotion: result.emotion,
                                confidence: result.confidence,
                                gamification: fallbackPayload,
                            };
                        });
                    }

                    return {
                        mood: result.mood,
                        label: moodLabel(result.mood),
                        emotion: result.emotion,
                        confidence: result.confidence,
                        gamification: payload,
                    };
                });
            })
            .finally(function () {
                service.stopCamera();
            });
    };
}());

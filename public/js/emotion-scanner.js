(function () {
    const video = document.getElementById('emotion-video');
    const canvas = document.getElementById('emotion-canvas');
    const placeholder = document.getElementById('scanner-placeholder');
    const startButton = document.getElementById('start-scan-btn');
    const stopButton = document.getElementById('stop-scan-btn');
    const saveButton = document.getElementById('save-scan-btn');
    const resultCard = document.getElementById('result-card');
    const emotionLabel = document.getElementById('emotion-label');
    const confidenceScore = document.getElementById('confidence-score');
    const emotionMessage = document.getElementById('emotion-message');
    const exerciseText = document.getElementById('exercise-text');
    const pointsValue = document.getElementById('points-value');
    const feedback = document.getElementById('save-feedback');
    const shell = document.querySelector('.emotion-scanner-shell');
    const liveResult = document.getElementById('scanner-live-result');
    const liveLabel = document.getElementById('scanner-live-label');

    const emotionConfig = {
        happy: {
            label: 'Heureux',
            message: 'Tu sembles motive aujourd hui !',
            exercise: 'Defi positif : complete 1 tache et gagne un badge energie.',
            points: 10,
        },
        sad: {
            label: 'Tristesse',
            message: 'Tu sembles un peu triste. Prends une pause.',
            exercise: 'Exercice : respiration 4-4-4 pendant 1 minute.',
            points: 15,
        },
        angry: {
            label: 'Stress ou tension',
            message: 'Tu sembles stresse ou tendu.',
            exercise: 'Exercice : pause calme + mini quiz relax.',
            points: 15,
        },
        neutral: {
            label: 'Neutre',
            message: 'Humeur stable detectee.',
            exercise: 'Defi : termine une activite pour ameliorer ton score.',
            points: 5,
        },
        fearful: {
            label: 'Emotion forte',
            message: 'Une emotion forte est detectee.',
            exercise: 'Exercice : pause guidee et concentration.',
            points: 10,
        },
        surprised: {
            label: 'Surprise',
            message: 'Une emotion forte est detectee.',
            exercise: 'Exercice : pause guidee et concentration.',
            points: 10,
        },
    };

    let intervalId = null;
    let latestResult = null;
    let modelsLoaded = false;
    let isDetecting = false;
    let scanStartedAt = null;
    let detectionMisses = 0;
    let expressionSamples = [];

    async function loadModels() {
        if (typeof faceapi === 'undefined') {
            throw new Error('La librairie face-api.js ne s est pas chargee. Verifiez votre connexion internet ou le CDN.');
        }

        if (modelsLoaded) {
            return;
        }

        emotionMessage.textContent = 'Chargement des modeles IA locaux...';
        await Promise.all([
            faceapi.nets.tinyFaceDetector.loadFromUri('/models/face-api'),
            faceapi.nets.faceLandmark68Net.loadFromUri('/models/face-api'),
            faceapi.nets.faceExpressionNet.loadFromUri('/models/face-api'),
        ]);
        modelsLoaded = true;
        emotionMessage.textContent = 'Modeles charges. Activation de la camera...';
    }

    async function startScanner() {
        try {
            startButton.disabled = true;
            await loadModels();
            const stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
            video.srcObject = stream;
            await video.play();
        placeholder.style.display = 'none';
        if (liveResult) {
            liveResult.hidden = true;
        }
        emotionMessage.textContent = 'Detection en cours...';
            emotionLabel.textContent = 'Analyse en cours';
            scanStartedAt = Date.now();
            detectionMisses = 0;
            stopButton.disabled = false;
            startButton.textContent = 'Scanner actif';

            resizeCanvas();
            window.addEventListener('resize', resizeCanvas);

            detectEmotion();
            intervalId = window.setInterval(detectEmotion, 850);
        } catch (error) {
            startButton.disabled = false;
            stopButton.disabled = true;
            startButton.textContent = 'Demarrer le scan';
            emotionMessage.textContent = 'Impossible d activer la webcam. Verifiez les autorisations du navigateur.';
            feedback.textContent = error.message || 'Erreur camera.';
        }
    }

    function stopScanner() {
        if (intervalId) {
            window.clearInterval(intervalId);
            intervalId = null;
        }

        if (video.srcObject) {
            video.srcObject.getTracks().forEach((track) => track.stop());
            video.srcObject = null;
        }

        const context = canvas.getContext('2d');
        context.clearRect(0, 0, canvas.width, canvas.height);
        placeholder.style.display = 'grid';
        placeholder.textContent = 'Scanner arrete. Cliquez sur Demarrer le scan pour recommencer.';
        if (liveResult) {
            liveResult.hidden = !latestResult;
        }
        emotionMessage.textContent = latestResult
            ? 'Scan arrete. Vous pouvez valider le dernier resultat detecte.'
            : 'Scanner arrete avant detection.';
        startButton.disabled = false;
        startButton.textContent = 'Demarrer le scan';
        stopButton.disabled = true;
    }

    function resizeCanvas() {
        const bounds = video.getBoundingClientRect();
        canvas.width = Math.max(1, Math.round(bounds.width));
        canvas.height = Math.max(1, Math.round(bounds.height));
        faceapi.matchDimensions(canvas, { width: canvas.width, height: canvas.height });
    }

    async function detectEmotion() {
        if (isDetecting || !video.videoWidth || !video.videoHeight) {
            return;
        }

        isDetecting = true;

        try {
            const detection = await detectWithRetries();

            const context = canvas.getContext('2d');
            context.clearRect(0, 0, canvas.width, canvas.height);

            if (!detection) {
                detectionMisses += 1;
                emotionLabel.textContent = 'Recherche du visage';
                confidenceScore.textContent = '0%';
                emotionMessage.textContent = detectionMisses < 6
                    ? 'Placez votre visage face a la camera, sans masquer les yeux et la bouche.'
                    : 'Le visage est difficile a detecter. Approchez-vous, ajoutez de la lumiere, puis continuez le scan.';
                saveButton.disabled = true;
                return;
            }

            detectionMisses = 0;

            const resized = faceapi.resizeResults(detection, {
                width: canvas.width,
                height: canvas.height,
            });
            faceapi.draw.drawDetections(canvas, resized);
            faceapi.draw.drawFaceLandmarks(canvas, resized);

            const result = addExpressionSample(detection.expressions);
            const emotion = normalizeEmotion(result.emotion);
            const confidence = result.confidence;

            updateResult(emotion, confidence, false);
        } catch (error) {
            detectionMisses += 1;
            emotionLabel.textContent = 'Analyse en cours';
            confidenceScore.textContent = '0%';
            emotionMessage.textContent = 'Le modele IA analyse la video. Gardez le visage face camera.';
            feedback.textContent = error.message || '';
            saveButton.disabled = true;
        } finally {
            isDetecting = false;
        }
    }

    async function detectWithRetries() {
        const options = [
            { inputSize: 416, scoreThreshold: 0.25, timeout: 2400 },
            { inputSize: 320, scoreThreshold: 0.18, timeout: 2200 },
            { inputSize: 224, scoreThreshold: 0.12, timeout: 2000 },
        ];

        for (const option of options) {
            const detection = await withTimeout(
                faceapi
                    .detectSingleFace(video, new faceapi.TinyFaceDetectorOptions({
                        inputSize: option.inputSize,
                        scoreThreshold: option.scoreThreshold,
                    }))
                    .withFaceLandmarks()
                    .withFaceExpressions(),
                option.timeout
            );

            if (detection) {
                return detection;
            }
        }

        return null;
    }

    function addExpressionSample(expressions) {
        const sample = { ...expressions };
        expressionSamples.push(sample);

        if (expressionSamples.length > 6) {
            expressionSamples.shift();
        }

        return bestAverageExpression(expressionSamples);
    }

    function bestAverageExpression(samples) {
        const totals = {};

        samples.forEach((sample) => {
            Object.entries(sample || {}).forEach(([emotion, score]) => {
                totals[emotion] = (totals[emotion] || 0) + Number(score || 0);
            });
        });

        const averaged = Object.entries(totals)
            .map(([emotion, total]) => [emotion, total / Math.max(1, samples.length)])
            .sort((a, b) => b[1] - a[1]);

        const strongest = averaged[0] || ['neutral', 0];
        const strongestNonNeutral = averaged.find(([emotion, score]) => emotion !== 'neutral' && score >= 0.18);

        if (strongest[0] === 'neutral' && strongestNonNeutral && strongest[1] - strongestNonNeutral[1] < 0.25) {
            return { emotion: strongestNonNeutral[0], confidence: strongestNonNeutral[1] };
        }

        return { emotion: strongest[0], confidence: strongest[1] };
    }

    function normalizeEmotion(emotion) {
        if (emotion === 'disgusted') {
            return 'angry';
        }

        return emotion;
    }

    function withTimeout(promise, timeoutMs) {
        return Promise.race([
            promise,
            new Promise((resolve) => {
                window.setTimeout(() => resolve(null), timeoutMs);
            }),
        ]);
    }

    function updateResult(emotion, confidence, fallback) {
        const config = emotionConfig[emotion] || emotionConfig.neutral;
        latestResult = { emotion, confidence, fallback: Boolean(fallback), ...config };

        emotionLabel.textContent = config.label;
        if (liveResult && liveLabel) {
            liveLabel.textContent = `${config.label} (${Math.round(confidence * 100)}%)`;
            liveResult.hidden = false;
        }
        confidenceScore.textContent = `${Math.round(confidence * 100)}%`;
        emotionMessage.textContent = fallback
            ? 'Resultat provisoire : le visage n est pas assez net pour une detection complete.'
            : config.message;
        exerciseText.textContent = config.exercise;
        pointsValue.textContent = shell.dataset.rewardAvailable === '1' ? `+${config.points}` : '0';
        saveButton.disabled = fallback || confidence < 0.15;

        resultCard.className = `result-card ${emotion}`;
    }

    async function saveScan() {
        if (!latestResult) {
            return;
        }

        saveButton.disabled = true;
        const response = await fetch('/gamification/emotion-scanner/save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                emotion: latestResult.emotion,
                confidence: latestResult.confidence,
                points: latestResult.points,
                exercise: latestResult.exercise,
            }),
        });

        const data = await response.json();
        feedback.textContent = data.message || 'Scan enregistre.';
        if (data.success) {
            pointsValue.textContent = `+${data.points}`;
            shell.dataset.rewardAvailable = '0';
            stopScanner();
        } else {
            saveButton.disabled = false;
        }
    }

    startButton.addEventListener('click', startScanner);
    stopButton.addEventListener('click', stopScanner);
    saveButton.addEventListener('click', saveScan);

    window.addEventListener('beforeunload', () => {
        if (intervalId) {
            window.clearInterval(intervalId);
        }

        if (video.srcObject) {
            video.srcObject.getTracks().forEach((track) => track.stop());
        }
    });
})();

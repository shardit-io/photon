const DEFAULT_LATITUDE = 43.238949
const DEFAULT_LONGITUDE = 76.889709

let yandexMapsLoader = null
let yandexMarkersLoader = null
let yandexPackagesRegistered = false

function normalizeCoordinate(value, min, max) {
    const coordinate = Number.parseFloat(value)

    if (Number.isNaN(coordinate) || coordinate === 0 || coordinate < min || coordinate > max) {
        return null
    }

    return coordinate
}

function hasCoordinates(latitude, longitude) {
    const lat = normalizeCoordinate(latitude, -90, 90)
    const lng = normalizeCoordinate(longitude, -180, 180)

    return lat !== null && lng !== null
}

function getCoordinates(latitude, longitude, defaultLatitude, defaultLongitude) {
    const lat = normalizeCoordinate(latitude, -90, 90)
    const lng = normalizeCoordinate(longitude, -180, 180)

    if (lat !== null && lng !== null) {
        return [lat, lng]
    }

    return [
        Number.isFinite(defaultLatitude) ? defaultLatitude : DEFAULT_LATITUDE,
        Number.isFinite(defaultLongitude) ? defaultLongitude : DEFAULT_LONGITUDE,
    ]
}

async function loadYandexMaps(apiKey, lang) {
    if (window.ymaps3) {
        await window.ymaps3.ready

        return window.ymaps3
    }

    if (!yandexMapsLoader) {
        yandexMapsLoader = new Promise((resolve, reject) => {
            const script = document.createElement('script')

            script.id = 'init-parties-yandex-map-v3-js'
            script.src = `https://api-maps.yandex.ru/v3/?apikey=${encodeURIComponent(apiKey)}&lang=${encodeURIComponent(lang)}`
            script.async = true
            script.onload = async () => {
                try {
                    await window.ymaps3.ready
                    resolve(window.ymaps3)
                } catch (error) {
                    reject(error)
                }
            }
            script.onerror = () => reject(new Error('Yandex Maps v3 script failed to load. Check API key and CSP.'))

            document.head.appendChild(script)
        })
    }

    return yandexMapsLoader
}

function registerYandexPackagesCdn() {
    if (yandexPackagesRegistered || !window.ymaps3?.import?.registerCdn) {
        return
    }

    window.ymaps3.import.registerCdn('https://cdn.jsdelivr.net/npm/{package}', [
        '@yandex/ymaps3-default-ui-theme@latest',
    ])

    yandexPackagesRegistered = true
}

async function loadYandexMarkerPackage() {
    if (window.__initPartiesYandexDefaultMarker) {
        return window.__initPartiesYandexDefaultMarker
    }

    if (!yandexMarkersLoader) {
        registerYandexPackagesCdn()

        yandexMarkersLoader = window.ymaps3.import('@yandex/ymaps3-default-ui-theme')
            .then((module) => {
                window.__initPartiesYandexDefaultMarker = module.YMapDefaultMarker

                return module.YMapDefaultMarker
            })
    }

    return yandexMarkersLoader
}

export default function yandexMapPoint({
    apiKey,
    lang,
    zoom,
    state,
    inputDebounce,
    defaultLatitude,
    defaultLongitude,
    latitude,
    longitude,
    mapEl,
}) {
    return {
        apiKey,
        lang,
        zoom,
        state,
        inputDebounce,
        defaultLatitude,
        defaultLongitude,
        latitude,
        longitude,
        mapEl,
        map: null,
        marker: null,
        listener: null,
        errorMessage: null,
        syncTimeout: null,
        isBooted: false,
        isInitializing: false,
        isDestroyed: false,

        async init() {
            if (this.isBooted || this.isInitializing) {
                return
            }

            if (!this.apiKey) {
                this.errorMessage = 'Не задан YANDEX_API_KEY в окружении.'

                return
            }

            this.isInitializing = true

            try {
                const ymaps3 = await loadYandexMaps(this.apiKey, this.lang)
                const YMapDefaultMarker = await loadYandexMarkerPackage()

                await this.waitForStableDom()

                if (this.isDestroyed || !this.$el?.isConnected || !this.mapEl?.isConnected || this.map) {
                    this.isInitializing = false
                    return
                }

                const [lat, lng] = getCoordinates(
                    this.latitude,
                    this.longitude,
                    this.defaultLatitude,
                    this.defaultLongitude,
                )

                this.map = new ymaps3.YMap(this.mapEl, {
                    location: {
                        center: [lng, lat],
                        zoom: this.zoom ?? 14,
                    },
                    behaviors: ['drag', 'scrollZoom', 'dblClick', 'pinchZoom'],
                })

                this.map.addChild(new ymaps3.YMapDefaultSchemeLayer())
                this.map.addChild(new ymaps3.YMapDefaultFeaturesLayer())

                this.listener = new ymaps3.YMapListener({
                    layer: 'any',
                    onClick: (_, event) => {
                        const coordinates = event?.coordinates

                        if (!Array.isArray(coordinates) || coordinates.length !== 2) {
                            return
                        }

                        this.latitude = coordinates[1]
                        this.longitude = coordinates[0]

                        this.updateMarker([coordinates[0], coordinates[1]])
                        this.syncState([coordinates[1], coordinates[0]])
                    },
                })

                this.map.addChild(this.listener)

                if (hasCoordinates(this.latitude, this.longitude)) {
                    this.marker = new YMapDefaultMarker({
                        coordinates: [lng, lat],
                        color: '#ef4444',
                    })

                    this.map.addChild(this.marker)
                    this.syncState([lat, lng])
                } else {
                    this.syncState(null)
                }

                this.$watch('latitude', () => this.queueInputSync())
                this.$watch('longitude', () => this.queueInputSync())

                this.isBooted = true
                this.isInitializing = false
            } catch (error) {
                this.isInitializing = false
                this.errorMessage = error?.message ?? 'Не удалось инициализировать Yandex Maps v3.'
                console.error('YandexMap init error:', error)
            }
        },

        async waitForStableDom() {
            await new Promise((resolve) => requestAnimationFrame(() => resolve()))
            await new Promise((resolve) => requestAnimationFrame(() => resolve()))
        },

        destroy() {
            this.isDestroyed = true
            this.isInitializing = false

            if (this.syncTimeout) {
                clearTimeout(this.syncTimeout)
            }

            try {
                if (this.marker && this.map) {
                    this.map.removeChild(this.marker)
                }
            } catch (error) {
            }

            try {
                if (this.listener && this.map) {
                    this.map.removeChild(this.listener)
                }
            } catch (error) {
            }

            try {
                this.map?.destroy?.()
            } catch (error) {
            }
        },

        queueInputSync() {
            if (!this.isBooted) {
                return
            }

            if (this.syncTimeout) {
                clearTimeout(this.syncTimeout)
            }

            this.syncTimeout = setTimeout(() => {
                const coordinates = getCoordinates(
                    this.latitude,
                    this.longitude,
                    this.defaultLatitude,
                    this.defaultLongitude,
                )

                if (hasCoordinates(this.latitude, this.longitude)) {
                    this.updateMarker([coordinates[1], coordinates[0]])
                    this.syncState(coordinates)
                } else {
                    this.syncState(null)
                }
            }, this.inputDebounce ?? 400)
        },

        updateMarker(coordinates) {
            if (!this.map || !Array.isArray(coordinates) || coordinates.length !== 2) {
                return
            }

            const [lng, lat] = coordinates

            if (!hasCoordinates(lat, lng)) {
                return
            }

            if (!this.marker) {
                loadYandexMarkerPackage().then((YMapDefaultMarker) => {
                    if (this.marker || !this.map || this.isDestroyed) {
                        return
                    }

                    this.marker = new YMapDefaultMarker({
                        coordinates: [lng, lat],
                        color: '#ef4444',
                    })

                    this.map.addChild(this.marker)
                })

                return
            }

            this.marker.update({
                coordinates: [lng, lat],
            })
        },

        syncState(coordinates) {
            if (!Array.isArray(coordinates) || coordinates.length !== 2) {
                this.state = null

                return
            }

            if (!hasCoordinates(coordinates[0], coordinates[1])) {
                this.state = null

                return
            }

            this.state = {
                lat: coordinates[0],
                lng: coordinates[1],
            }
        },
    }
}

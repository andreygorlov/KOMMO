const express = require('express');
const path = require('path');
const cors = require('cors');
const axios = require('axios');
const https = require('https');
const tough = require('tough-cookie');
const { wrapper } = require('axios-cookiejar-support');

const app = express();
const PORT = 3001;

// Create cookie jar for Senzey API to maintain separate session
const cookieJar = new tough.CookieJar();

// Create axios instance with cookie support to maintain separate session
// This ensures API calls don't interfere with user's browser session
const axiosInstance = wrapper(axios.create({
    jar: cookieJar,
    withCredentials: true,
    maxRedirects: 0,
    timeout: 10000
}));

// Enable CORS
app.use(cors());
app.use(express.json());

// Kommo API settings
const KOMMO_TOKEN = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiIsImp0aSI6ImU0OWEyZDJlZTA3MzdlNWU0N2MxYmRjMGJhMTJmMTBiOGY5NThkNDhkNzQ0NWY1MzcyZTQyOGFjNDRkODFhMDY0Y2FiMTgwNThjMjI5ZDFkIn0.eyJhdWQiOiI3ZjQxYzM3Ny1hN2I1LTQ1ZmEtYWI4Yi1jNzQ0YWI0YmNkNWUiLCJqdGkiOiJlNDlhMmQyZWUwNzM3ZTVlNDdjMWJkYzBiYTEyZjEwYjhmOTU4ZDQ4ZDc0NDVmNTM3MmU0MjhhYzQ0ZDgxYTA2NGNhYjE4MDU4YzIyOWQxZCIsImlhdCI6MTc2ODY2OTg3NCwibmJmIjoxNzY4NjY5ODc0LCJleHAiOjE5MjYzNzQ0MDAsInN1YiI6IjkxNzEyMjciLCJncmFudF90eXBlIjoiIiwiYWNjb3VudF9pZCI6MzI2MDM4MDMsImJhc2VfZG9tYWluIjoia29tbW8uY29tIiwidmVyc2lvbiI6Miwic2NvcGVzIjpbImNybSIsImZpbGVzIiwiZmlsZXNfZGVsZXRlIiwibm90aWZpY2F0aW9ucyIsInB1c2hfbm90aWZpY2F0aW9ucyJdLCJoYXNoX3V1aWQiOiI1MTY1OGJlYy0xZTAyLTQwOWMtYTg5NC1mNzAwZDEyYjQ3NmEiLCJ1c2VyX2ZsYWdzIjowLCJhcGlfZG9tYWluIjoiYXBpLWMua29tbW8uY29tIn0.hEOOMIJOndD0j1PXR-uBwHaiGRMrN71sGmIZ0DN0xm_cIc4aR5msGtQ3tvIHYr4B4IbF_WvlSyPr4TRmTV7bjwWVOthXnKiTdmbdFQSsiD3aViII5sEUhAhQoPChcSbWKxgbVHaikyLpHFN6NR_xbCrXn95VF3pqXiPOCPSkcoYsYRKuOrOjbZ_ePDLktZBo_ngbSahsuy7Z7brPdgNczt1Jk1_apIWDKBOpXFTxYNQk_qSW_05rnRDja0GxceU-KP9g3OSO0hToPkCeuFnZhGTiV8q1EbRA95bPV7Zn1yMiA4aAFEyhCuoVKooCc3T9mofLDMKqL8TXhCGR795JlQ';
const SUBDOMAIN = 'plusdesign24';
const API_BASE = `https://${SUBDOMAIN}.kommo.com/api/v4`;

// Senzey API settings
const SENZEY_ACCOUNT = 'plusdesign';
const SENZEY_USERNAME = 'plusdesign64327';
const SENZEY_PASSWORD = 'Lz2DJyu52Y';
const SENZEY_API_BASE = `https://${SENZEY_ACCOUNT}.senzey.com/extapi/client/list.php`;

// Proxy endpoint for Senzey API - must be before static files
app.get('/api/senzey/search', async (req, res) => {
    console.log('Senzey search endpoint called:', req.query);
    try {
        const { phone } = req.query;
        
        if (!phone) {
            console.log('No phone provided');
            return res.status(400).json({ success: 0, message: 'מספר טלפון נדרש' });
        }

        // Remove dashes and spaces from phone number
        const cleanPhone = phone.replace(/[\s-]/g, '');

        // Build URL according to Senzey API documentation format
        // https://[account name].senzey.com/extapi/client/list.php?username=[username]&password=[password]&fields=[listOfField]&[filter]&incl_pclient=TRUE
        const fields = 'id,name,email1,phone,mobile,address,city,birthday,identify_number,comments,registration_date,user_type';
        const url = `${SENZEY_API_BASE}?username=${encodeURIComponent(SENZEY_USERNAME)}&password=${encodeURIComponent(SENZEY_PASSWORD)}&fields=${encodeURIComponent(fields)}&x_phone=${encodeURIComponent(cleanPhone)}&incl_pclient=TRUE`;
        
        console.log(`Senzey API: GET ${url.replace(SENZEY_PASSWORD, '***')}`);

        // Use axios instance that maintains session
        // Note: This API call creates a new session, but it's isolated to the server
        // and shouldn't affect the user's browser session with Senzey
        const response = await axiosInstance.get(url, {
            headers: {
                'Content-Type': 'application/json; charset=utf-8',
                'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
            },
            timeout: 10000
        });

        res.json(response.data);
    } catch (error) {
        console.error('Senzey API error:', error.message);
        if (error.response) {
            res.status(error.response.status).json(error.response.data);
        } else {
            res.status(500).json({ success: 0, message: error.message });
        }
    }
});

// Test endpoint to verify server is running - must be before static files
app.get('/api/test', (req, res) => {
    res.json({ status: 'ok', message: 'השרת רץ תקין' });
});

// Proxy endpoint for Kommo API - must be before static files
app.use('/api/kommo', async (req, res) => {
    try {
        // Extract the path after /api/kommo
        // When using app.use('/api/kommo'), req.path already has /api/kommo removed
        const apiPath = req.path || '/';
        const url = `${API_BASE}${apiPath}`;
        
        console.log(`Proxy: ${req.method} ${url} (original: ${req.originalUrl})`);
        
        const config = {
            method: req.method,
            url: url,
            headers: {
                'Authorization': `Bearer ${KOMMO_TOKEN}`,
                'Content-Type': 'application/json'
            }
        };

        // Add query parameters
        if (Object.keys(req.query).length > 0) {
            config.params = req.query;
        }

        // Add body for POST/PUT/PATCH
        if (['POST', 'PUT', 'PATCH'].includes(req.method) && req.body) {
            config.data = req.body;
            console.log('Request body:', JSON.stringify(req.body, null, 2));
        }

        const response = await axios(config);
        res.json(response.data);
    } catch (error) {
        console.error('Proxy error:', error.message);
        if (error.response) {
            res.status(error.response.status).json(error.response.data);
        } else {
            res.status(500).json({ error: error.message });
        }
    }
});

// Serve static files - MUST be last
app.use(express.static(__dirname));

// Start server
app.listen(PORT, () => {
    console.log(`\n✅ שרת רץ על: http://localhost:${PORT}`);
    console.log(`📄 פתח בדפדפן: http://localhost:${PORT}/add-lead.html`);
    console.log(`🔍 חיפוש לקוח: http://localhost:${PORT}/search-client.html`);
    console.log(`🧪 בדיקת שרת: http://localhost:${PORT}/api/test`);
    console.log(`🔍 Endpoint חיפוש: http://localhost:${PORT}/api/senzey/search?phone=0525608873\n`);
});

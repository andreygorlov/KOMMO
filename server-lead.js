const express = require('express');
const path = require('path');
const cors = require('cors');
const axios = require('axios');

const app = express();
const PORT = 3001;

// Enable CORS
app.use(cors());
app.use(express.json());

// Kommo API settings
const KOMMO_TOKEN = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiIsImp0aSI6ImU0OWEyZDJlZTA3MzdlNWU0N2MxYmRjMGJhMTJmMTBiOGY5NThkNDhkNzQ0NWY1MzcyZTQyOGFjNDRkODFhMDY0Y2FiMTgwNThjMjI5ZDFkIn0.eyJhdWQiOiI3ZjQxYzM3Ny1hN2I1LTQ1ZmEtYWI4Yi1jNzQ0YWI0YmNkNWUiLCJqdGkiOiJlNDlhMmQyZWUwNzM3ZTVlNDdjMWJkYzBiYTEyZjEwYjhmOTU4ZDQ4ZDc0NDVmNTM3MmU0MjhhYzQ0ZDgxYTA2NGNhYjE4MDU4YzIyOWQxZCIsImlhdCI6MTc2ODY2OTg3NCwibmJmIjoxNzY4NjY5ODc0LCJleHAiOjE5MjYzNzQ0MDAsInN1YiI6IjkxNzEyMjciLCJncmFudF90eXBlIjoiIiwiYWNjb3VudF9pZCI6MzI2MDM4MDMsImJhc2VfZG9tYWluIjoia29tbW8uY29tIiwidmVyc2lvbiI6Miwic2NvcGVzIjpbImNybSIsImZpbGVzIiwiZmlsZXNfZGVsZXRlIiwibm90aWZpY2F0aW9ucyIsInB1c2hfbm90aWZpY2F0aW9ucyJdLCJoYXNoX3V1aWQiOiI1MTY1OGJlYy0xZTAyLTQwOWMtYTg5NC1mNzAwZDEyYjQ3NmEiLCJ1c2VyX2ZsYWdzIjowLCJhcGlfZG9tYWluIjoiYXBpLWMua29tbW8uY29tIn0.hEOOMIJOndD0j1PXR-uBwHaiGRMrN71sGmIZ0DN0xm_cIc4aR5msGtQ3tvIHYr4B4IbF_WvlSyPr4TRmTV7bjwWVOthXnKiTdmbdFQSsiD3aViII5sEUhAhQoPChcSbWKxgbVHaikyLpHFN6NR_xbCrXn95VF3pqXiPOCPSkcoYsYRKuOrOjbZ_ePDLktZBo_ngbSahsuy7Z7brPdgNczt1Jk1_apIWDKBOpXFTxYNQk_qSW_05rnRDja0GxceU-KP9g3OSO0hToPkCeuFnZhGTiV8q1EbRA95bPV7Zn1yMiA4aAFEyhCuoVKooCc3T9mofLDMKqL8TXhCGR795JlQ';
const SUBDOMAIN = 'plusdesign24';
const API_BASE = `https://${SUBDOMAIN}.kommo.com/api/v4`;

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

// Serve static files
app.use(express.static(__dirname));

// Start server
app.listen(PORT, () => {
    console.log(`\n✅ שרת רץ על: http://localhost:${PORT}`);
    console.log(`📄 פתח בדפדפן: http://localhost:${PORT}/add-lead.html\n`);
});

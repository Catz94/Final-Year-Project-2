# Smart Hospital Triage System for Optimizing Doctor Workflow Efficiency

## Project Overview

The Smart Hospital Triage System is an AI-assisted healthcare project designed to support patient intake and improve hospital triage workflows.

The system allows patients to describe their symptoms through a voice-enabled kiosk. Faster-Whisper converts speech into text, while a locally hosted AI model conducts an interview, recommends an appropriate hospital department, and generates a draft medical summary for doctors to review.

## Key Features

### Patient Kiosk
- Patient identity verification and registration
- Multilingual voice input and speech recognition
- AI-assisted patient interviews
- Department recommendations
- Automated queue ticket generation

### Doctor Workstation
- Patient queue management
- AI-generated medical summaries
- Medical summary review and editing
- Patient medical history review
- Department transfer management

### Administrator Dashboard
- Doctor account management
- Department management
- Patient visit records
- AI model configuration
- Interview timing settings

## Technologies Used

| Technology | Purpose |
|---|---|
| Laravel | Web application framework |
| PHP | Backend application development |
| Blade & JavaScript | User interface development |
| Python | Local speech recognition service |
| FastAPI | Local API integration |
| Faster-Whisper | Speech-to-text processing |
| Ollama | Local AI model deployment |
| Gemma 3:4B | AI interview and medical summary generation |
| MySQL | Database management |

## Project Objectives

1. To develop a kiosk-based patient intake system that recommends hospital departments based on patient-reported symptoms.
2. To integrate speech-to-text processing into the patient intake workflow.
3. To generate draft medical summaries that can be reviewed and edited by doctors.

## Limitations

This system is developed as an academic prototype. Speech recognition and AI-generated information may contain inaccuracies and require further improvement.

The system is intended to support healthcare professionals and does not replace professional medical diagnosis or clinical judgement.

## Project Information

- Student: Lim Lu Haw
- Student ID: B240021A
- Supervisor: Ts. So Yong Quay
- Programme: Bachelor of Software Engineering (Hons)
- Institution: Southern University College
- Project: Final Year Project 2
- Year: 2026

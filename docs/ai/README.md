# Agent context

Read `../../README.md`, `../ARCHITECTURE.md` and `../THREAT-MODEL.md` before changing public contracts. Storage owns
upload policy and file paths; UI owns HTML escaping and URL validation; Assets owns external asset publication.
Keep the caller responsible for authorization and tenant selection. Preserve no-JavaScript form behavior.

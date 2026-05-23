# Changelog

All notable changes to this project will be documented in this file.

## [1.0.0] — 2026-05-23

### Added
- MCP Server with Tools, Resources, and Prompts primitives
- JSON-RPC 2.0 protocol engine with batch support
- PHP 8.4 attributes: `#[McpTool]`, `#[McpResource]`, `#[McpPrompt]`, `#[McpParam]`
- Attribute-based auto-discovery with `AttributeScanner`
- Stdio transport for local AI tool integration (Claude Desktop, etc.)
- Streamable HTTP transport (single endpoint POST/GET)
- MCP Client for connecting to external MCP servers (HTTP + stdio)
- Schema generation from PHP method signatures
- Schema validation for tool arguments
- Protocol version negotiation (2024-11-05, 2025-03-26)
- Session management via `MCP-Session-Id` header
- MLC configuration support
- PSR-15 middleware for router integration
- DI Provider for bootstrap

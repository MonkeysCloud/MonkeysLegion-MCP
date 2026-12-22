# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

- Add opt-in official SDK adapters for stdio and Streamable HTTP.
- Require authentication for the legacy HTTP entry points, enforce exact Origin allowlists, and limit JSON-RPC request bodies. Existing HTTP deployments must configure a token before upgrading.
- Add SDK OAuth protected-resource discovery, scoped tool registration, and optional tool audit logging. Scoped tools are not exposed by legacy or stdio transports.
- Add optional principal-bound sessions, DELETE teardown, and POST SSE progress for handshake-era clients. The modern protocol remains stateless.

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

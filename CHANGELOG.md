# Changelog

## [0.1.0](https://github.com/getmilpa/filtered-queries/compare/v0.1.2...v0.1.0) (2026-12-19)


### Features

* scaffold milpa/filtered-queries zero-ORM capability package ([c686a9d](https://github.com/getmilpa/filtered-queries/commit/c686a9d58ffa095d5f6b35b8c515df4d1f6aad96))


### Bug Fixes

* require symfony/polyfill-mbstring for UTF-8 case folding ([#2](https://github.com/getmilpa/filtered-queries/issues/2)) ([d8ae775](https://github.com/getmilpa/filtered-queries/commit/d8ae775020f5b730d0d0c4787684ab8c0144da31))

## [0.1.2](https://github.com/getmilpa/filtered-queries/compare/v0.1.1...v0.1.2) (2026-12-19)

### Bug Fixes

* Run the release guard directly when Release Please creates a release and exclude the publishing run from the wait.
* Reject incomplete checks or active workflows when the release guard times out.

## [0.1.1](https://github.com/getmilpa/filtered-queries/compare/v0.1.0...v0.1.1) (2026-12-17)

### Bug Fixes

* Require `symfony/polyfill-mbstring` so UTF-8 case folding in `QuerySpec` and `UniqueIndex` works on minimal PHP runtimes without `ext-mbstring`.

## 0.1.0 (2026-12-14)


### Features

* scaffold milpa/filtered-queries zero-ORM capability package ([c686a9d](https://github.com/getmilpa/filtered-queries/commit/c686a9d58ffa095d5f6b35b8c515df4d1f6aad96))

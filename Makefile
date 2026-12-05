RM = rm -rf
VERSION = $(shell git describe --tags --abbrev=0)

all: test doc

doc:
	cd Docs ; git clone https://github.com/depage/depage-docu.git depage-docu || true
	( cat Docs/Doxyfile ; echo "PROJECT_NUMBER=$(VERSION)" ) | doxygen -

test:
	$(MAKE) -C Tests/docker test

# PHP version compatibility checks
compat: vendor/bin/phpcs
	vendor/bin/phpcs

# code style, check only (use `vendor/bin/php-cs-fixer fix` to apply)
cs: vendor/bin/php-cs-fixer
	vendor/bin/php-cs-fixer check --diff

clean:
	$(RM) Docs/depage-docu/ Docs/html/ vendor/ Tests/.phpunit.cache/

.PHONY: all test clean doc compat cs



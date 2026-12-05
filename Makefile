RM = rm -rf

all: test doc

doc:
	cd Docs ; git clone https://github.com/depage/depage-docu.git depage-docu || true
	( cat Docs/Doxyfile ; echo "PROJECT_NUMBER=$(VERSION)" ) | doxygen -

test:
	$(MAKE) -C Tests/docker test

clean:
	$(RM) Docs/depage-docu/ Docs/html/ vendor/ Tests/.phpunit.cache/

.PHONY: all test clean doc


